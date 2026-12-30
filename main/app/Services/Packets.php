<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Trip;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Loose goods of a trip, one packet for each order, so nothing is weighed at the door.
 * A packet's number follows the order number, so it stays the same for the whole trip.
 */
class Packets
{
    /** Product id => its packets: no, order_id, number, name, quantity, size. */
    public static function of(Trip $trip): Collection
    {
        return DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')
            ->join('products as p', 'p.id', '=', 'i.product_id')
            ->where('o.trip_id', $trip->id)->where('p.per_order', true)
            ->orderBy('i.product_id')->orderBy('o.number')
            ->get(['i.product_id', 'i.quantity', 'p.unit', 'o.id as order_id', 'o.number', 'o.name'])
            ->groupBy('product_id')
            ->map(fn (Collection $rows) => $rows->values()->map(fn ($row, $i) => (object) [
                'no' => $i + 1, 'order_id' => $row->order_id, 'number' => $row->number, 'name' => $row->name,
                'quantity' => (int) $row->quantity, 'size' => self::size($row->unit, (int) $row->quantity),
            ]));
    }

    /** 3 of "1 কেজি" is "3 কেজি". A size that does not start with a plain number is written "3 × size". */
    public static function size(string $unit, int $quantity): string
    {
        if (preg_match('/^(\d+)\s*(\D+)$/u', $unit, $m)) {
            $amount = (int) $m[1] * $quantity;

            return $m[2] === 'টি' ? $amount.'টি' : "$amount $m[2]";
        }

        return "$quantity × $unit";
    }

    /** The total of one product's packets. */
    public static function total(Product $product, Collection $packets): string
    {
        return self::size($product->unit, (int) $packets->sum('quantity'));
    }
}
