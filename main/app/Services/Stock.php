<?php

namespace App\Services;

use App\Exceptions\UserError;
use App\Models\CollectionPoint;
use App\Models\Lot;
use App\Models\SupplierProduct;
use App\Models\Trip;
use Illuminate\Support\Facades\DB;

/**
 * Moves goods between a trip and the places they came from, at the exact cost they were taken at.
 * Goods from a supplier change what the partner owes; goods from an own store change its lots.
 * Call it inside a transaction that has locked the trip.
 */
class Stock
{
    public function collect(Trip $trip, CollectionPoint $point, int $product, int $quantity): void
    {
        if ($point->kind === 'own_store') {
            foreach ($this->takeFromLots($trip, $point, $product, $quantity) as [$n, $cost]) {
                $this->row('collections', $trip, $product, $point->id, $n, $cost);
            }

            return;
        }
        $price = SupplierProduct::where(['point_id' => $point->id, 'product_id' => $product])->value('cost_price')
            ?? throw new UserError(t('errors.reload'));
        $this->row('collections', $trip, $product, $point->id, $quantity, $quantity * $price);
        $this->owe($trip, $point->id, $product, 'collected', $quantity, $quantity * $price);
    }

    /** Before collection is completed: the saved quantity is lowered. */
    public function handBack(Trip $trip, CollectionPoint $point, int $product, int $quantity): void
    {
        $cost = $this->giveBack($trip, $point, $product, $quantity, 'handed_back');
        $this->row('collections', $trip, $product, $point->id, -$quantity, -$cost);
    }

    /** After delivery: goods the customer did not take. */
    public function return(Trip $trip, CollectionPoint $point, int $product, int $quantity): void
    {
        $cost = $this->giveBack($trip, $point, $product, $quantity, 'returned');
        $this->row('returns', $trip, $product, $point->id, $quantity, $cost);
    }

    /** A return that was written too high. The goods go back on the trip at the same cost. */
    public function undoReturn(Trip $trip, CollectionPoint $point, int $product, int $quantity): void
    {
        if ($point->kind === 'own_store') {
            foreach ($this->takeFromLots($trip, $point, $product, $quantity) as [$n, $cost]) {
                $this->row('returns', $trip, $product, $point->id, -$n, -$cost);
            }

            return;
        }
        $layers = Layers::from(DB::table('returns')->where(['trip_id' => $trip->id, 'point_id' => $point->id, 'product_id' => $product, 'outside' => false])
            ->orderBy('id')->get(['quantity', 'cost']));
        $cost = array_sum(array_column($layers->take($quantity), 'cost'));
        $this->row('returns', $trip, $product, $point->id, -$quantity, -$cost);
        $this->owe($trip, $point->id, $product, 'correction', $quantity, $cost);
    }

    /**
     * What is left from an outside purchase goes to the own store as a new lot at the price paid,
     * or is kept by the partner when there is no store. Any earlier entry is taken back first.
     */
    public function placeOutside(Trip $trip, int $product, int $quantity, ?int $store): void
    {
        $this->undoOutside($trip, $product);
        if (! $quantity) {
            return;
        }
        $bought = DB::table('outside_purchases')->where(['trip_id' => $trip->id, 'product_id' => $product])
            ->selectRaw('sum(quantity) as quantity, sum(total_paid) as cost')->first();
        $cost = intdiv($bought->cost * $quantity, $bought->quantity);
        $this->row('returns', $trip, $product, $store, $quantity, $cost, ['outside' => true]);
        if ($store) {
            $lot = Lot::create([
                'point_id' => $store, 'product_id' => $product, 'bought_on' => now()->toDateString(), 'created_by' => auth()->id(), 'source' => 'outside_return',
                'quantity' => $quantity, 'remaining' => $quantity, 'total_cost' => $cost, 'remaining_cost' => $cost,
            ]);
            $this->move($trip, $lot->id, $quantity, $cost, 'outside');
        }
    }

    private function undoOutside(Trip $trip, int $product): void
    {
        $placed = DB::table('returns')->where(['trip_id' => $trip->id, 'product_id' => $product, 'outside' => true])
            ->groupBy('point_id')->havingRaw('sum(quantity) <> 0')
            ->selectRaw('point_id, sum(quantity) as quantity, sum(cost) as cost')->get();
        foreach ($placed as $row) {
            if ($row->point_id) {
                $lot = Lot::where(['point_id' => $row->point_id, 'product_id' => $product, 'source' => 'outside_return'])
                    ->whereIn('id', DB::table('lot_movements')->where(['trip_id' => $trip->id, 'reason' => 'outside'])->select('lot_id'))
                    ->where('remaining', '>', 0)->lockForUpdate()->first();
                if ($lot?->remaining !== (int) $row->quantity) {
                    throw new UserError(t('errors.lot_used'));
                }
                $lot->update(['remaining' => 0, 'remaining_cost' => 0]);
                $this->move($trip, $lot->id, -$row->quantity, -$row->cost, 'outside');
            }
            $this->row('returns', $trip, $product, $row->point_id, -$row->quantity, -$row->cost, ['outside' => true]);
        }
    }

    /** Takes the last collected units first, so the cost is the one they were collected at. */
    private function giveBack(Trip $trip, CollectionPoint $point, int $product, int $quantity, string $reason): int
    {
        $layers = $this->held($trip, $point, $product);
        $cost = 0;
        foreach ($layers->take($quantity) as $part) {
            $cost += $part['cost'];
            if ($part['lot']) {
                $lot = Lot::lockForUpdate()->findOrFail($part['lot']);
                $lot->update(['remaining' => $lot->remaining + $part['quantity'], 'remaining_cost' => $lot->remaining_cost + $part['cost']]);
                $this->move($trip, $lot->id, $part['quantity'], $part['cost'], $reason);
            }
        }
        if ($point->kind === 'supplier') {
            $this->owe($trip, $point->id, $product, $reason, $quantity, -$cost);
        }

        return $cost;
    }

    /** What the trip still holds from this place. */
    private function held(Trip $trip, CollectionPoint $point, int $product): Layers
    {
        $where = ['trip_id' => $trip->id, 'point_id' => $point->id, 'product_id' => $product];
        if ($point->kind === 'own_store') {
            return Layers::from(DB::table('lot_movements as m')->join('lots as l', 'l.id', '=', 'm.lot_id')
                ->where(['m.trip_id' => $trip->id, 'l.point_id' => $point->id, 'l.product_id' => $product])->where('m.reason', '<>', 'outside')
                ->orderBy('m.id')->selectRaw('m.lot_id as lot, -m.quantity as quantity, -m.cost as cost')->get());
        }

        return Layers::from([
            ...DB::table('collections')->where($where)->orderBy('id')->get(['quantity', 'cost']),
            ...DB::table('returns')->where($where)->where('outside', false)->orderBy('id')->selectRaw('-quantity as quantity, -cost as cost')->get(),
        ]);
    }

    /** Oldest lots first. A lot's units always add up to exactly what was paid for it. */
    private function takeFromLots(Trip $trip, CollectionPoint $point, int $product, int $quantity): array
    {
        $parts = [];
        $lots = Lot::where(['point_id' => $point->id, 'product_id' => $product])->where('remaining', '>', 0)
            ->orderBy('id')->lockForUpdate()->get()->sortBy([['bought_on', 'asc'], ['id', 'asc']]);
        if ($lots->sum('remaining') < $quantity) {
            throw new UserError(t('errors.store_short', ['n' => $lots->sum('remaining')]), "quantity.$product");
        }
        foreach ($lots as $lot) {
            if (! $quantity) {
                break;
            }
            $n = min($quantity, $lot->remaining);
            $cost = $n === $lot->remaining ? $lot->remaining_cost : intdiv($lot->remaining_cost * $n, $lot->remaining);
            $lot->update(['remaining' => $lot->remaining - $n, 'remaining_cost' => $lot->remaining_cost - $cost]);
            $this->move($trip, $lot->id, -$n, -$cost, 'collected');
            $parts[] = [$n, $cost];
            $quantity -= $n;
        }

        return $parts;
    }

    private function row(string $table, Trip $trip, int $product, ?int $point, int $quantity, int $cost, array $more = []): void
    {
        DB::table($table)->insert($more + [
            'partner_id' => $trip->partner_id, 'trip_id' => $trip->id, 'product_id' => $product, 'point_id' => $point,
            'quantity' => $quantity, 'cost' => $cost, 'user_id' => auth()->id(),
        ]);
    }

    private function owe(Trip $trip, int $point, int $product, string $type, int $quantity, int $amount): void
    {
        DB::table('supplier_ledger')->insert([
            'partner_id' => $trip->partner_id, 'point_id' => $point, 'amount' => $amount, 'type' => $type, 'entry_date' => now()->toDateString(),
            'trip_id' => $trip->id, 'product_id' => $product, 'quantity' => $quantity, 'user_id' => auth()->id(),
        ]);
    }

    private function move(Trip $trip, int $lot, int $quantity, int $cost, string $reason): void
    {
        DB::table('lot_movements')->insert([
            'partner_id' => $trip->partner_id, 'lot_id' => $lot, 'quantity' => $quantity, 'cost' => $cost,
            'reason' => $reason, 'trip_id' => $trip->id, 'user_id' => auth()->id(),
        ]);
    }
}
