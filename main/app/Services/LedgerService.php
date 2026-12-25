<?php

namespace App\Services;

use App\Exceptions\UserError;
use App\Models\CollectionPoint;
use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\Trip;
use App\Models\User;
use App\Support\Once;
use Illuminate\Support\Facades\DB;

/** Money the partner receives or pays, outside a trip. Ledgers only ever get new rows. */
class LedgerService
{
    /** How each supplier entry is shown. A correction is a return that was written too high. */
    public const SUPPLIER_KINDS = ['collected' => 'taken', 'handed_back' => 'taken', 'returned' => 'returned', 'correction' => 'returned', 'paid' => 'paid'];

    /** Units of goods in a supplier entry, seen from its kind. */
    public static function units(object $row): int
    {
        return in_array($row->type, ['handed_back', 'correction'], true) ? -$row->quantity : $row->quantity;
    }

    /** Clears the oldest order first. */
    public function receiveFromCustomer(int $id, string $key, int $amount, string $date, ?string $note): void
    {
        Once::run($key, "customer.receive.$id", function () use ($id, $amount, $date, $note) {
            Customer::lockForUpdate()->findOrFail($id);
            $dues = self::customerDues($id);
            if ($amount > array_sum($dues)) {
                throw new UserError(t('errors.over_due', ['due' => taka(array_sum($dues)), 'typed' => taka($amount)]), 'amount');
            }
            foreach (DeliveryService::oldestFirst($dues, $amount) as $order => $part) {
                CustomerLedger::insert(['partner_id' => auth()->user()->partner_id, 'customer_id' => $id, 'order_id' => $order, 'amount' => -$part,
                    'type' => 'received_by_partner', 'entry_date' => $date, 'note' => $note, 'user_id' => auth()->id()]);
            }
        });
    }

    /** @return array<int, int> order id => still owed, oldest first */
    public static function customerDues(int $customer): array
    {
        return CustomerLedger::where('customer_id', $customer)->groupBy('order_id')->havingRaw('sum(amount) > 0')->orderByRaw('min(id)')
            ->selectRaw('order_id, sum(amount) as amount')->pluck('amount', 'order_id')->map(fn ($n) => (int) $n)->all();
    }

    public function paySupplier(int $id, string $key, int $amount, string $date, ?string $note): void
    {
        Once::run($key, "supplier.pay.$id", function () use ($id, $amount, $date, $note) {
            $supplier = CollectionPoint::where('kind', 'supplier')->lockForUpdate()->findOrFail($id);
            $payable = self::payables($id)[$id]->total ?? 0;
            if ($amount > $payable) {
                throw new UserError(t('errors.over_payable', ['due' => taka(max(0, $payable))]), 'amount');
            }
            DB::table('supplier_ledger')->insert(['partner_id' => $supplier->partner_id, 'point_id' => $id, 'amount' => -$amount, 'type' => 'paid',
                'entry_date' => $date, 'note' => $note, 'user_id' => auth()->id()]);
            Live::supplierPaid($supplier->partner_id);
        });
    }

    /**
     * What each supplier is owed: until yesterday, today, and in total. A payment made today counts
     * against the older part first. Below zero is an advance.
     *
     * @return array<int, object{old: int, today: int, total: int}>
     */
    public static function payables(?int $point = null): array
    {
        $today = now()->toDateString();

        return DB::table('supplier_ledger')->when($point, fn ($q) => $q->where('point_id', $point))->groupBy('point_id')
            ->selectRaw("point_id, sum(amount) AS total,
                coalesce(sum(amount) FILTER (WHERE entry_date < ? OR type = 'paid'), 0) AS old,
                coalesce(sum(amount) FILTER (WHERE entry_date >= ? AND type <> 'paid'), 0) AS today", [$today, $today])
            ->get()->mapWithKeys(function ($row) {
                [$old, $new] = [(int) $row->old, (int) $row->today];
                if ($old < 0 || $new < 0) { // one side covers the other
                    [$old, $new] = $old < 0 && $old + $new > 0 ? [0, $old + $new] : [$old + $new, 0];
                }

                return [$row->point_id => (object) ['old' => $old, 'today' => $new, 'total' => $old + $new]];
            })->all();
    }

    /** টাকা পেয়েছি: a delivery man pays back money that was short. */
    public function receiveFromMan(int $id, string $key, int $amount): void
    {
        Once::run($key, "man.receive.$id", function () use ($id, $amount) {
            $man = User::where('role', 'delivery_man')->lockForUpdate()->findOrFail($id);
            $short = (int) DB::table('delivery_man_ledger')->where('delivery_man_id', $id)->sum('amount');
            if ($amount > $short) {
                throw new UserError(t('errors.over_short', ['due' => taka(max(0, $short))]), 'amount');
            }
            DB::table('delivery_man_ledger')->insert(['partner_id' => $man->partner_id, 'delivery_man_id' => $id, 'amount' => -$amount,
                'type' => 'received', 'entry_date' => now()->toDateString(), 'user_id' => auth()->id()]);
        });
    }

    /** When the reason for extra cash is found later, a new entry with a note lowers it. */
    public function correctExtraCash(int $tripId, string $key, int $amount, string $note): void
    {
        Once::run($key, "extra.correct.$tripId", function () use ($tripId, $amount, $note) {
            $trip = Trip::where('stage', 'closed')->lockForUpdate()->findOrFail($tripId);
            $extra = (int) DB::table('extra_cash_ledger')->where('trip_id', $tripId)->sum('amount');
            if ($amount > $extra) {
                throw new UserError(t('errors.over_extra', ['due' => taka($extra)]), 'amount');
            }
            DB::table('extra_cash_ledger')->insert(['partner_id' => $trip->partner_id, 'delivery_man_id' => $trip->delivery_man_id, 'trip_id' => $tripId,
                'amount' => -$amount, 'type' => 'correction', 'entry_date' => now()->toDateString(), 'note' => $note, 'user_id' => auth()->id()]);
        });
    }
}
