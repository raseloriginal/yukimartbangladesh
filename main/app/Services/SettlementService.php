<?php

namespace App\Services;

use App\Exceptions\UserError;
use App\Models\Settlement;
use App\Models\Trip;
use App\Support\Once;
use Illuminate\Support\Facades\DB;

/** The delivery man hands in the trip's money, and the partner confirms or declines it. */
class SettlementService
{
    /** One settlement per trip. Sending it again after a decline writes over the numbers; every step is logged. */
    public function submit(int $id, string $key, int $otherExpense, ?string $note, int $cash, int $seenPayable): void
    {
        Once::run($key, "settlement.submit.$id", function () use ($id, $otherExpense, $note, $cash, $seenPayable) {
            $trip = TripService::lock($id, ['delivering']);
            if ($trip->orders()->where('status', 'out_for_delivery')->exists()) {
                throw new UserError(t('errors.orders_left'));
            }
            if (! TripGoods::of($trip)->every->returnsDone()) {
                throw new UserError(t('errors.returns_left'));
            }
            $this->setOtherExpense($trip, $otherExpense, $note);
            $totals = TripTotals::of($trip);
            if ($totals->payable !== $seenPayable) {
                throw new UserError(t('errors.settlement_changed', ['total' => taka($totals->payable)]));
            }
            if ($totals->payable < 0) {
                throw new UserError(t('errors.expenses_too_high'));
            }
            Settlement::updateOrCreate(['trip_id' => $trip->id], [
                'status' => 'submitted',
                'opening_cash' => $totals->opening, 'ordered_value' => $totals->ordered, 'lost_discount' => $totals->lostDiscount,
                'delivered_value' => $totals->delivered, 'returned_value' => $totals->returned, 'new_due' => $totals->newDue, 'old_due' => $totals->oldDue,
                'collection' => $totals->collection, 'expenses' => $totals->expenses, 'payable' => $totals->payable,
                'cash_in_hand' => $cash, 'difference' => $totals->payable - $cash, 'goods_cost' => $totals->goodsCost,
            ]);
            $trip->update(['stage' => 'submitted']);
            $this->log($trip, 'submitted');
            Live::changed($trip);
        });
    }

    /** He takes it back to correct something, before the partner confirms. */
    public function withdraw(int $id, string $key): void
    {
        $this->reopen($id, $key, 'withdrawn', null);
    }

    public function decline(int $id, string $key, string $note): void
    {
        $this->reopen($id, $key, 'declined', $note);
    }

    /** Short goes on the delivery man's balance. Over is kept apart: it is not profit and does not lower his balance. */
    public function confirm(int $id, string $key, int $seenPayable, int $seenCash): void
    {
        Once::run($key, "settlement.confirm.$id", function () use ($id, $seenPayable, $seenCash) {
            $trip = TripService::lock($id, ['submitted']);
            $settlement = $trip->settlement;
            if ($settlement->payable !== $seenPayable || $settlement->cash_in_hand !== $seenCash) {
                throw new UserError(t('errors.settlement_resent'));
            }
            $settlement->update(['status' => 'confirmed']);
            $this->log($trip, 'confirmed');
            $row = ['partner_id' => $trip->partner_id, 'delivery_man_id' => $trip->delivery_man_id, 'trip_id' => $trip->id,
                'entry_date' => now()->toDateString(), 'user_id' => auth()->id()];
            if ($settlement->difference > 0) {
                DB::table('delivery_man_ledger')->insert($row + ['amount' => $settlement->difference, 'type' => 'short']);
            } elseif ($settlement->difference < 0) {
                DB::table('extra_cash_ledger')->insert($row + ['amount' => -$settlement->difference, 'type' => 'over']);
            }
            $trip->update(['stage' => 'closed']);
            Live::changed($trip);
        });
    }

    private function reopen(int $id, string $key, string $event, ?string $note): void
    {
        Once::run($key, "settlement.$event.$id", function () use ($id, $event, $note) {
            $trip = TripService::lock($id, ['submitted']);
            $trip->settlement->update(['status' => $event]);
            $trip->update(['stage' => 'delivering']);
            $this->log($trip, $event, $note);
            Live::changed($trip);
        });
    }

    private function setOtherExpense(Trip $trip, int $amount, ?string $note): void
    {
        $now = TripTotals::of($trip);
        if ($now->otherExpense === $amount && $now->otherNote === ($amount ? $note : null)) {
            return;
        }
        foreach ([[-$now->otherExpense, $now->otherNote], [$amount, $note]] as [$change, $why]) {
            if ($change) {
                DB::table('trip_expenses')->insert(['partner_id' => $trip->partner_id, 'trip_id' => $trip->id, 'amount' => $change, 'note' => $why, 'user_id' => auth()->id()]);
            }
        }
    }

    private function log(Trip $trip, string $event, ?string $note = null): void
    {
        DB::table('settlement_events')->insert(['partner_id' => $trip->partner_id, 'trip_id' => $trip->id, 'event' => $event, 'note' => $note, 'user_id' => auth()->id()]);
    }
}
