<?php

namespace App\Services;

use App\Exceptions\UserError;
use App\Models\CollectionPoint;
use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\Order;
use App\Models\Trip;
use App\Support\Once;
use Illuminate\Support\Facades\DB;

/** What happens at the customer's door, and what goes back afterwards. */
class DeliveryService
{
    public const CANCEL_REASONS = ['not_wanted', 'nobody_home', 'no_answer', 'no_address', 'other'];

    public function __construct(private Stock $stock) {}

    /**
     * Hands over the goods and takes the money, in one action.
     *
     * @param  array<int, int>|null  $taken  product id => units; null = everything
     * @param  int  $seenTotal  what the page asked the customer for, old due included
     */
    public function deliver(int $tripId, int $orderId, string $key, ?array $taken, int $paid, int $seenTotal): void
    {
        Once::run($key, "order.deliver.$orderId", function () use ($tripId, $orderId, $taken, $paid, $seenTotal) {
            [$trip, $order] = $this->lockOrder($tripId, $orderId, ['out_for_delivery']);
            $all = $taken === null || $order->items->every(fn ($i) => ($taken[$i->product_id] ?? 0) === $i->quantity);
            foreach ($order->items as $item) {
                $quantity = $all ? $item->quantity : ($taken[$item->product_id] ?? 0);
                if ($quantity > $item->quantity) {
                    throw new UserError(t('errors.took_too_many', ['n' => $item->quantity]), "taken.$item->product_id");
                }
                $item->taken = $quantity;
            }
            if (! $order->items->sum('taken')) {
                throw new UserError(t('errors.took_nothing'));
            }
            $order->items->each->save();
            $order->update([
                'status' => $all ? 'delivered' : 'partially_delivered',
                'final_total' => self::finalTotal($order),
                'finished_at' => now(),
            ]);
            $this->takePayment($trip, $order, $paid, $seenTotal);
            TripService::log($order, $order->status);
            Live::changed($trip);
        });
    }

    /** Taking less ends the coupon. The delivery cost stays as it was, so free stays free. */
    public static function finalTotal(Order $order): int
    {
        if ($order->items->every(fn ($i) => $i->taken === $i->quantity)) {
            return $order->total;
        }

        return $order->items->sum(fn ($i) => $i->price * $i->taken) + $order->delivery_cost;
    }

    /** Until the partner confirms the settlement, a wrong amount is taken back and written again. */
    public function correctPayment(int $tripId, int $orderId, string $key, int $paid, int $seenTotal): void
    {
        Once::run($key, "order.payment.$orderId", function () use ($tripId, $orderId, $paid, $seenTotal) {
            [$trip, $order] = $this->lockOrder($tripId, $orderId, ['delivered', 'partially_delivered']);
            Customer::lockForUpdate()->findOrFail($order->customer_id);
            foreach (CustomerLedger::where('door_order_id', $order->id)->groupBy('order_id')->havingRaw('sum(amount) <> 0')
                ->selectRaw('order_id, sum(amount) as amount')->get() as $row) {
                $this->ledger($trip, $order, $row->order_id, -$row->amount, 'correction');
            }
            $before = DB::table('order_payments')->where('order_id', $order->id)
                ->selectRaw('sum(amount) as amount, sum(for_order) as for_order, sum(for_old_due) as for_old_due')->first();
            $this->paymentRow($trip, $order, -$before->for_order, -$before->for_old_due);
            $this->takePayment($trip, $order, $paid, $seenTotal);
            TripService::log($order, 'payment_corrected', taka((int) $before->amount).' → '.taka($paid));
            Live::changed($trip);
        });
    }

    /** What to ask for: this order, and older dues. As if nothing was paid yet for this order at its door. */
    public static function toCollect(Order $order): object
    {
        $rows = CustomerLedger::where('customer_id', $order->customer_id)
            ->where(fn ($q) => $q->whereNull('door_order_id')->orWhere('door_order_id', '<>', $order->id))
            ->groupBy('order_id')->orderByRaw('min(id)')->selectRaw('order_id, sum(amount) as amount')->pluck('amount', 'order_id');
        // Negative when the partner already received money for this order after its delivery.
        $order_due = max(0, ($order->final_total ?? $order->total) + min(0, (int) ($rows[$order->id] ?? 0)));
        $old = $rows->except($order->id)->map(fn ($n) => (int) $n)->filter(fn (int $n) => $n > 0);

        return (object) ['order' => $order_due, 'old' => $old->sum(), 'dues' => $old, 'total' => $order_due + $old->sum()];
    }

    /** This order is paid first. Only the extra clears older dues, oldest first. */
    private function takePayment(Trip $trip, Order $order, int $paid, int $seenTotal): void
    {
        Customer::lockForUpdate()->findOrFail($order->customer_id);
        $ask = self::toCollect($order);
        if ($ask->total !== $seenTotal) {
            throw new UserError(t('errors.amount_changed', ['total' => taka($ask->total)]));
        }
        if ($paid > $ask->total) {
            throw new UserError(t('errors.paid_too_much', ['max' => taka($ask->total)]), 'paid');
        }
        $forOrder = min($paid, $ask->order);
        $this->paymentRow($trip, $order, $forOrder, $paid - $forOrder);
        $this->ledger($trip, $order, $order->id, $order->final_total - $forOrder, 'order_due');
        foreach (self::oldestFirst($ask->dues->all(), $paid - $forOrder) as $old => $amount) {
            $this->ledger($trip, $order, $old, -$amount, 'collected_by_delivery_man');
        }
    }

    /**
     * @param  array<int, int>  $dues  order id => due, oldest first
     * @return array<int, int> order id => how much of the money clears it
     */
    public static function oldestFirst(array $dues, int $money): array
    {
        $clears = [];
        foreach ($dues as $order => $due) {
            if ($money <= 0) {
                break;
            }
            $clears[$order] = min($due, $money);
            $money -= $clears[$order];
        }

        return $clears;
    }

    public function cancel(int $tripId, int $orderId, string $key, string $reason): void
    {
        Once::run($key, "order.door-cancel.$orderId", function () use ($tripId, $orderId, $reason) {
            [$trip, $order] = $this->lockOrder($tripId, $orderId, ['out_for_delivery']);
            $order->update(['status' => 'cancelled', 'cancel_reason' => $reason, 'finished_at' => now()]);
            TripService::log($order, 'cancelled', $reason);
            Live::changed($trip);
        });
    }

    /** Standing at the door, for next time. The customer's own pin is set only when this is their saved address. */
    public function saveLocation(int $tripId, int $orderId, float $lat, float $lng): void
    {
        DB::transaction(function () use ($tripId, $orderId, $lat, $lng) {
            [, $order] = $this->lockOrder($tripId, $orderId, ['out_for_delivery']);
            $order->update(['lat' => $lat, 'lng' => $lng]);
            if (! $order->hasNewAddress()) {
                $order->customer->update(['lat' => $lat, 'lng' => $lng]);
            }
        });
    }

    /**
     * Where the goods nobody took were given back. The numbers are totals, so saving again corrects them.
     *
     * @param  array<int, array<int, int>>  $quantities  product id => [point id => units]
     * @param  array<int, int>  $seen  product id => units the page asked about
     */
    public function saveReturns(int $tripId, string $key, array $quantities, array $seen, ?int $store): void
    {
        Once::run($key, "trip.returns.$tripId", function () use ($tripId, $quantities, $seen, $store) {
            $trip = TripService::lock($tripId, ['delivering']);
            $stores = CollectionPoint::where('kind', 'own_store')->where('active', true)->orderBy('id')->pluck('id');
            if ($store && ! $stores->contains($store)) {
                throw new UserError(t('errors.reload'));
            }
            $store ??= $stores->first();
            foreach (TripGoods::of($trip) as $product => $row) {
                if ($row->leftover() !== ($seen[$product] ?? 0)) {
                    throw new UserError(t('errors.trip_changed'));
                }
                $wanted = $quantities[$product] ?? [];
                foreach ($wanted as $point => $quantity) {
                    $limit = $row->got[$point] ?? 0;
                    if ($quantity > $limit) {
                        throw new UserError(t('errors.return_too_many', ['n' => $limit]), "quantity.$product.$point");
                    }
                }
                if (array_sum($wanted) !== $row->leftoverForPoints()) {
                    throw new UserError(t('errors.return_sum', ['n' => $row->leftoverForPoints()]), "quantity.$product");
                }
                foreach ($row->got + $row->returned as $point => $_) {
                    $change = ($wanted[$point] ?? 0) - ($row->returned[$point] ?? 0);
                    if ($change) {
                        $place = CollectionPoint::findOrFail($point);
                        $change > 0 ? $this->stock->return($trip, $place, $product, $change) : $this->stock->undoReturn($trip, $place, $product, -$change);
                    }
                }
                if ($row->outsideReturned !== $row->leftoverOutside() || ($row->outsideReturned && $row->outsideStore !== $store)) {
                    $this->stock->placeOutside($trip, $product, $row->leftoverOutside(), $store);
                }
            }
            Live::changed($trip);
        });
    }

    /** @return array{Trip, Order} */
    private function lockOrder(int $tripId, int $orderId, array $statuses): array
    {
        $trip = TripService::lock($tripId, ['delivering']);
        $order = Order::with('items', 'customer')->where('trip_id', $trip->id)->lockForUpdate()->findOrFail($orderId);
        if (! in_array($order->status, $statuses, true)) {
            throw new UserError(t('errors.order_done', ['status' => t('status.'.$order->status)]));
        }

        return [$trip, $order];
    }

    private function paymentRow(Trip $trip, Order $order, int $forOrder, int $forOldDue): void
    {
        DB::table('order_payments')->insert(['partner_id' => $trip->partner_id, 'order_id' => $order->id, 'trip_id' => $trip->id,
            'amount' => $forOrder + $forOldDue, 'for_order' => $forOrder, 'for_old_due' => $forOldDue, 'user_id' => auth()->id()]);
    }

    private function ledger(Trip $trip, Order $door, int $order, int $amount, string $type): void
    {
        if ($amount) {
            DB::table('customer_ledger')->insert(['partner_id' => $trip->partner_id, 'customer_id' => $door->customer_id, 'order_id' => $order, 'amount' => $amount,
                'type' => $type, 'entry_date' => now()->toDateString(), 'trip_id' => $trip->id, 'door_order_id' => $door->id, 'user_id' => auth()->id()]);
        }
    }
}
