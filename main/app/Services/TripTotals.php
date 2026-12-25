<?php

namespace App\Services;

use App\Models\Trip;
use Illuminate\Support\Facades\DB;

/** The money of one trip, worked out from its records. All amounts are paisa. */
final class TripTotals
{
    public int $orders = 0;

    public int $finished = 0;

    public int $opening = 0;

    public int $ordered = 0;

    public int $outForDelivery = 0;

    public int $delivered = 0;

    public int $returned = 0;

    /** A coupon ends when a customer takes less, so the goods they did take cost more. */
    public int $lostDiscount = 0;

    public int $newDue = 0;

    public int $oldDue = 0;

    public int $collection = 0;

    public int $outside = 0;

    public int $otherExpense = 0;

    public ?string $otherNote = null;

    public int $expenses = 0;

    /** Opening cash + total collection - expenses */
    public int $payable = 0;

    public int $goodsCost = 0;

    public static function of(Trip $trip): self
    {
        $t = new self;
        $sum = fn (string $table, string $column) => (int) DB::table($table)->where('trip_id', $trip->id)->sum($column);

        foreach ($trip->orders()->with('items')->get() as $order) {
            $t->orders++;
            $t->ordered += $order->total;
            if ($order->isDelivered()) {
                $notTaken = $order->items->sum(fn ($i) => $i->price * ($i->quantity - $i->taken));
                $t->delivered += $order->final_total;
                $t->returned += $notTaken;
                $t->lostDiscount += $notTaken ? $order->discount : 0;
            } elseif ($order->status === 'cancelled') {
                $t->returned += $order->total;
            } else {
                $t->outForDelivery += $order->total;
                $t->finished--;
            }
            $t->finished++;
        }
        $t->opening = $trip->cash();
        $t->collection = $sum('order_payments', 'amount');
        $t->oldDue = $sum('order_payments', 'for_old_due');
        $t->newDue = $t->delivered - $sum('order_payments', 'for_order');
        $t->outside = $sum('outside_purchases', 'total_paid');
        $t->otherExpense = $sum('trip_expenses', 'amount');
        $t->otherNote = $t->otherExpense ? DB::table('trip_expenses')->where('trip_id', $trip->id)->orderByDesc('id')->value('note') : null;
        $t->expenses = $t->outside + $t->otherExpense;
        $t->payable = $t->opening + $t->collection - $t->expenses;
        $t->goodsCost = $sum('collections', 'cost') + $t->outside - $sum('returns', 'cost');

        return $t;
    }

    /** Gross margin, before other expenses. Only the partner sees it. */
    public function margin(): int
    {
        return $this->delivered - $this->goodsCost;
    }
}
