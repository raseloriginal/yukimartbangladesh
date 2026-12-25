<?php

namespace App\Services;

use App\Models\Trip;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Every product of a trip: how many are needed, where they came from, and what is left over.
 * Each row: id, need, delivered, got (point id => units), outside, outside_paid, returned (point id => units), outside_returned.
 */
class TripGoods
{
    public static function of(Trip $trip): Collection
    {
        $goods = [];
        $row = function (int $id) use (&$goods): object {
            return $goods[$id] ??= new TripProduct($id);
        };
        $items = DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')->where('o.trip_id', $trip->id)
            ->groupBy('i.product_id')->selectRaw("i.product_id,
                coalesce(sum(i.quantity) FILTER (WHERE o.status IN ('dispatched', 'out_for_delivery')), 0) AS need,
                coalesce(sum(i.taken) FILTER (WHERE o.status IN ('delivered', 'partially_delivered')), 0) AS delivered")->get();
        foreach ($items as $i) {
            $row($i->product_id)->need = (int) $i->need;
            $row($i->product_id)->delivered = (int) $i->delivered;
        }
        $sums = fn (string $table) => DB::table($table)->where('trip_id', $trip->id);
        foreach ($sums('collections')->groupBy('product_id', 'point_id')->selectRaw('product_id, point_id, sum(quantity) AS n, sum(cost) AS cost')->get() as $c) {
            if ($c->n > 0) {
                $row($c->product_id)->got[$c->point_id] = (int) $c->n;
                $row($c->product_id)->cost[$c->point_id] = (int) $c->cost;
            }
        }
        foreach ($sums('outside_purchases')->groupBy('product_id')->selectRaw('product_id, sum(quantity) AS n, sum(total_paid) AS paid')->get() as $o) {
            $row($o->product_id)->outside = (int) $o->n;
            $row($o->product_id)->outsidePaid = (int) $o->paid;
        }
        foreach ($sums('returns')->groupBy('product_id', 'point_id', 'outside')->selectRaw('product_id, point_id, outside, sum(quantity) AS n')->get() as $r) {
            if ($r->outside) {
                $row($r->product_id)->outsideReturned += (int) $r->n;
                $row($r->product_id)->outsideStore = $r->n ? $r->point_id : $row($r->product_id)->outsideStore;
            } elseif ($r->n) {
                $row($r->product_id)->returned[$r->point_id] = (int) $r->n;
            }
        }
        ksort($goods);

        return collect($goods);
    }
}
