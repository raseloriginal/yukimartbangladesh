<?php

namespace App\Services;

use App\Exceptions\UserError;
use App\Models\Area;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Trip;
use App\Support\Once;
use Illuminate\Support\Facades\DB;

class OrderService
{
    public function __construct(private Slots $slots) {}

    /**
     * An order taken on a phone call. It is saved as Confirmed.
     *
     * @param  array{phone: string, slot: string, items: array<int, int>, seen_total: int, customer: ?array}  $input
     */
    public function addPhoneOrder(string $key, array $input): int
    {
        return Once::run($key, 'order.add', function () use ($input) {
            $customer = $this->findOrAddCustomer($input['phone'], $input['customer']);
            $slot = $this->slots->pick($this->slots->forOffice(), $input['slot']);
            $area = Area::findOrFail($customer->area_id);
            if ($area->delivery_cost === null) {
                throw new UserError(t('errors.area_cost_not_set', ['area' => $area->name]), 'phone');
            }

            $lines = $this->lines($input['items']);
            $totals = OrderTotals::of($lines, $area->delivery_cost, $this->freeMin());
            $this->checkSeenTotal($totals['total'], $input['seen_total'], $lines);

            $order = Order::create([
                'number' => DB::scalar('SELECT app.next_order_number()'),
                'customer_id' => $customer->id,
                'source' => 'phone',
                'status' => 'confirmed',
                'area_cost' => $area->delivery_cost,
                'created_by' => auth()->id(),
                ...$customer->only('name', 'phone', 'area_id', 'address', 'landmark', 'lat', 'lng'),
                ...$slot,
                ...$totals,
            ]);
            $this->saveLines($order, $lines);
            $this->log($order, 'confirmed');

            return $order->id;
        });
    }

    /** Saves changed quantities, and confirms the order when asked to. */
    public function update(int $id, string $key, array $items, int $seenTotal, bool $confirm): void
    {
        Once::run($key, "order.update.$id", function () use ($id, $items, $seenTotal, $confirm) {
            $order = $this->lockEditable($id);
            $lines = $this->lines($items, $order);
            $coupon = $order->coupon_id ? ['type' => $order->coupon_type, 'value' => $order->coupon_value, 'min' => $order->coupon_min] : null;
            $totals = OrderTotals::of($lines, $order->area_cost, $this->freeMin(), $coupon);
            $this->checkSeenTotal($totals['total'], $seenTotal, $lines);

            $before = $order->items->pluck('quantity', 'product_id')->all();
            $after = array_column($lines, 'quantity', 'product_id');
            ksort($before);
            ksort($after);
            if ($before !== $after) {
                $this->saveLines($order, $lines);
                $order->update($totals);
                $this->log($order, 'edited');
                $order->trip && Live::changed($order->trip);
            }
            if ($confirm && $order->status === 'new') {
                $order->update(['status' => 'confirmed']);
                $this->log($order, 'confirmed');
            }
        });
    }

    public function cancel(int $id, string $key): void
    {
        Once::run($key, "order.cancel.$id", function () use ($id) {
            $order = $this->lockEditable($id);
            $trip = $order->trip;
            // It leaves the trip and its totals. The delivery man hands back what he already took for it.
            $order->update(['status' => 'cancelled', 'trip_id' => null, 'finished_at' => now()]);
            $this->log($order, 'cancelled');
            $trip && Live::changed($trip);
        });
    }

    public function changeSlot(int $id, string $key, string $slot): void
    {
        Once::run($key, "order.slot.$id", function () use ($id, $slot) {
            $order = $this->lockEditable($id);
            if ($order->trip_id) {
                throw new UserError(t('errors.order_locked', ['status' => t('status.'.$order->status)]));
            }
            $order->update($this->slots->pick($this->slots->forOffice(), $slot));
            $this->log($order, 'slot_changed', $order->slotLabel());
        });
    }

    /** Only when someone taps to save it after the call. The old map pin belonged to the old address. */
    public function saveAddressToCustomer(int $id, string $key): void
    {
        Once::run($key, "order.address.$id", function () use ($id) {
            $order = Order::findOrFail($id);
            Customer::lockForUpdate()->findOrFail($order->customer_id)
                ->update($order->only('area_id', 'address', 'landmark', 'lat', 'lng'));
        });
    }

    private function findOrAddCustomer(string $phone, ?array $new): Customer
    {
        $saved = Customer::where('phone', $phone)->first();
        if ($saved) {
            return $saved;
        }
        if (! $new) {
            throw new UserError(t('errors.customer_details'), 'name');
        }
        // Two people may add the same number at once; the second one uses the first one's record.
        Customer::insertOrIgnore([...$new, 'phone' => $phone, 'partner_id' => auth()->user()->partner_id]);

        return Customer::where('phone', $phone)->firstOrFail();
    }

    /**
     * Products already on the order keep the price they were ordered at. New ones use today's.
     *
     * @param  array<int, int>  $quantities  product id => quantity
     */
    private function lines(array $quantities, ?Order $order = null): array
    {
        $quantities = array_filter($quantities);
        if (! $quantities) {
            throw new UserError(t('errors.no_items'), 'items');
        }

        $old = $order ? $order->items->keyBy('product_id') : collect();
        $products = Product::findMany(array_keys($quantities))->keyBy('id');

        return array_map(function (int $id) use ($quantities, $old, $products) {
            $product = $products[$id] ?? throw new UserError(t('errors.product_gone'), 'items');
            if (isset($old[$id])) {
                $line = $old[$id]->only('name', 'unit', 'price');
            } elseif ($product->active) {
                $line = ['name' => $product->name, 'unit' => $product->unit, 'price' => $product->selling_price];
            } else {
                throw new UserError(t('errors.product_off', ['name' => $product->name]), 'items');
            }

            return ['product_id' => $id, ...$line, 'quantity' => $quantities[$id]];
        }, array_keys($quantities));
    }

    private function saveLines(Order $order, array $lines): void
    {
        $order->items()->whereNotIn('product_id', array_column($lines, 'product_id'))->delete();
        foreach ($lines as $line) {
            $order->items()->updateOrCreate(['product_id' => $line['product_id']], $line);
        }
    }

    /** The customer was told an amount on the phone. If a price changed meanwhile, say so before saving. */
    private function checkSeenTotal(int $total, int $seen, array $lines): void
    {
        if ($total !== $seen) {
            throw new UserError(t('errors.total_changed', ['total' => taka($total)]), 'items', [
                'prices' => array_column($lines, 'price', 'product_id'),
                'free_min' => $this->freeMin(),
            ]);
        }
    }

    private function lockEditable(int $id): Order
    {
        // A trip is always locked before its orders, so the office and the delivery man take turns.
        if (auth()->user()->isPartner() && $trip = Order::findOrFail($id)->trip_id) {
            Trip::lockForUpdate()->find($trip);
        }
        $order = Order::with('items')->lockForUpdate()->findOrFail($id);
        if (! $order->isEditable()) {
            throw new UserError(t('errors.order_locked', ['status' => t('status.'.$order->status)]));
        }

        return $order;
    }

    private function freeMin(): ?int
    {
        return auth()->user()->partner()->value('free_delivery_min');
    }

    private function log(Order $order, string $event, ?string $note = null): void
    {
        $order->events()->create(['event' => $event, 'note' => $note, 'user_id' => auth()->id()]);
    }
}
