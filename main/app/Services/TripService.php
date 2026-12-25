<?php

namespace App\Services;

use App\Exceptions\UserError;
use App\Models\Area;
use App\Models\CollectionPoint;
use App\Models\Order;
use App\Models\Slot;
use App\Models\Trip;
use App\Models\User;
use App\Support\Once;
use Illuminate\Support\Facades\DB;

/** Sending orders out, and collecting the products. */
class TripService
{
    public const OPEN_TRIPS_PER_MAN = 2;

    public function __construct(private Stock $stock) {}

    /** Takes every confirmed order of these areas, day and slot. Two people sending at once never take the same order. */
    public function dispatch(string $key, array $input): int
    {
        return Once::run($key, 'trip.dispatch', function () use ($input) {
            $areas = Area::orderBy('id')->findOrFail($input['area_ids'])->keyBy('id');
            $slot = Slot::findOrFail($input['slot_id']);
            $man = User::where(['role' => 'delivery_man', 'active' => true])->findOrFail($input['delivery_man_id']);

            // The second of two dispatches waits here, then finds the orders already gone.
            $orders = self::waiting($input['date'], $slot->id)->whereIn('area_id', $areas->keys())->orderBy('id')->lockForUpdate()->get();
            if ($orders->isEmpty()) {
                throw new UserError(t('errors.nothing_to_send'));
            }
            if ($orders->count() !== $input['seen_count'] || $orders->sum('total') !== $input['seen_total']) {
                throw new UserError(t('errors.orders_changed'));
            }
            DB::select('SELECT pg_advisory_xact_lock(?, ?)', [1, $man->id]);
            if (Trip::where('delivery_man_id', $man->id)->where('stage', '<>', 'closed')->count() >= self::OPEN_TRIPS_PER_MAN) {
                throw new UserError(t('errors.two_trips', ['name' => $man->name]), 'delivery_man_id');
            }
            $with = $areas->only($orders->pluck('area_id')->all()); // a chosen area without orders is left out
            $trip = Trip::create([
                'area_id' => $with->first()->id, 'area_names' => $with->pluck('name')->join(', '), 'delivery_date' => $input['date'], 'delivery_man_id' => $man->id, 'created_by' => auth()->id(), 'stage' => 'collecting',
                'slot_name' => $slot->name, 'slot_starts_at' => $slot->starts_at, 'slot_ends_at' => $slot->ends_at,
            ]);
            $this->addCashEntry($trip, 'opening', $input['opening_cash']);
            foreach ($orders as $order) {
                $order->update(['status' => 'dispatched', 'trip_id' => $trip->id]);
                $order->events()->create(['event' => 'dispatched', 'user_id' => auth()->id()]);
            }
            Live::changed($trip);

            return $trip->id;
        });
    }

    public static function waiting(string $date, int $slot)
    {
        return Order::where('status', 'confirmed')->whereDate('delivery_date', $date)->where('slot_id', $slot);
    }

    public function addCash(int $id, string $key, int $amount): void
    {
        Once::run($key, "trip.cash.$id", function () use ($id, $amount) {
            $trip = self::lock($id, ['collecting', 'delivering']);
            $this->addCashEntry($trip, 'added', $amount);
            Live::changed($trip);
        });
    }

    private function addCashEntry(Trip $trip, string $kind, int $amount): void
    {
        DB::table('trip_cash_entries')->insert(['partner_id' => $trip->partner_id, 'trip_id' => $trip->id, 'kind' => $kind,
            'amount' => $amount, 'user_id' => auth()->id(), 'user_role' => auth()->user()->role]);
    }

    /**
     * Saves how many units were taken at one place. The numbers are the totals for that place,
     * so a lower number hands units back.
     *
     * @param  array<int, int>  $quantities  product id => units
     * @param  array<int, int>  $before  product id => units the page showed as saved
     * @param  array<int, int>  $prices  product id => cost price the page showed (suppliers only)
     */
    public function collect(int $id, int $pointId, string $key, array $quantities, array $before, array $prices): void
    {
        Once::run($key, "trip.collect.$id.$pointId", function () use ($id, $pointId, $quantities, $before, $prices) {
            $trip = self::lock($id, ['collecting']);
            $point = CollectionPoint::findOrFail($pointId);
            $goods = TripGoods::of($trip);
            $costs = $point->kind === 'supplier' && $point->active
                ? DB::table('supplier_products')->where('point_id', $point->id)->pluck('cost_price', 'product_id') : collect();
            ksort($quantities);
            foreach ($quantities as $product => $quantity) {
                $row = $goods[$product] ?? throw new UserError(t('errors.trip_changed'));
                $saved = $row->got[$point->id] ?? 0;
                if ($saved !== ($before[$product] ?? 0)) {
                    throw new UserError(t('errors.trip_changed'));
                }
                $more = $quantity - $saved;
                if ($more > $row->remaining()) {
                    throw new UserError(t('errors.too_many', ['n' => $saved + $row->remaining()]), "quantity.$product");
                }
                if ($more > 0) {
                    if ($point->kind === 'supplier' && ($costs[$product] ?? null) !== ($prices[$product] ?? null)) {
                        throw new UserError(t('errors.cost_changed'));
                    }
                    $this->stock->collect($trip, $point, $product, $more);
                } elseif ($more < 0) {
                    $this->stock->handBack($trip, $point, $product, -$more);
                }
            }
            Live::changed($trip);
        });
    }

    /** The quantity is always everything still missing. The money is a trip expense. */
    public function buyOutside(int $id, string $key, int $product, int $seenQuantity, int $paid): void
    {
        Once::run($key, "trip.outside.$id", function () use ($id, $product, $seenQuantity, $paid) {
            $trip = self::lock($id, ['collecting']);
            $missing = (TripGoods::of($trip)[$product] ?? null)?->remaining() ?? 0;
            if (! $missing || $missing !== $seenQuantity) {
                throw new UserError(t('errors.trip_changed'));
            }
            $this->outsideRow($trip, $product, $missing, $paid);
            Live::changed($trip);
        });
    }

    /** Corrects what was paid, with a second row for the difference. */
    public function correctOutside(int $id, string $key, int $product, int $paid): void
    {
        Once::run($key, "trip.outside.fix.$id.$product", function () use ($id, $product, $paid) {
            $trip = self::lock($id, ['collecting', 'delivering']);
            $row = TripGoods::of($trip)[$product] ?? null;
            if (! $row?->outside) {
                throw new UserError(t('errors.trip_changed'));
            }
            if ($paid === $row->outsidePaid) {
                return;
            }
            $this->outsideRow($trip, $product, 0, $paid - $row->outsidePaid);
            if ($row->outsideReturned) { // those units went to the store at the old price
                $this->stock->placeOutside($trip, $product, $row->outsideReturned, $row->outsideStore);
            }
            Live::changed($trip);
        });
    }

    private function outsideRow(Trip $trip, int $product, int $quantity, int $paid): void
    {
        DB::table('outside_purchases')->insert(['partner_id' => $trip->partner_id, 'trip_id' => $trip->id, 'product_id' => $product,
            'quantity' => $quantity, 'total_paid' => $paid, 'user_id' => auth()->id()]);
    }

    /** Collection completed: the orders are now out for delivery. */
    public function complete(int $id, string $key): void
    {
        Once::run($key, "trip.complete.$id", function () use ($id) {
            $trip = self::lock($id, ['collecting']);
            foreach (TripGoods::of($trip) as $row) {
                if ($row->remaining()) {
                    throw new UserError(t('errors.still_needed'));
                }
                if ($row->leftoverForPoints()) {
                    throw new UserError(t('errors.hand_back_first'));
                }
            }
            foreach ($trip->orders()->where('status', 'dispatched')->lockForUpdate()->get() as $order) {
                $order->update(['status' => 'out_for_delivery']);
                self::log($order, 'out_for_delivery');
            }
            $trip->update(['stage' => 'delivering']);
            Live::changed($trip);
        });
    }

    /**
     * Every action on a trip locks it first, so they happen one after another.
     * Always lock the trip, then its order, then the customer.
     */
    public static function lock(int $id, array $stages): Trip
    {
        $trip = Trip::lockForUpdate()->findOrFail($id);
        if (! in_array($trip->stage, $stages, true)) {
            throw new UserError(t('errors.trip_moved_on'));
        }

        return $trip;
    }

    public static function log(Order $order, string $event, ?string $note = null): void
    {
        // Not through the model: the delivery man may add an event but not read them back.
        DB::table('order_events')->insert(['partner_id' => $order->partner_id, 'order_id' => $order->id, 'event' => $event, 'note' => $note, 'user_id' => auth()->id()]);
    }
}
