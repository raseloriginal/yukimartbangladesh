<?php

namespace App\Services;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What a supplier sees: only their own rows and cost prices. Row Level Security picks the rows. */
class SupplierAccount
{
    private const DAYS_PER_PAGE = 30;

    private Collection $goods;

    public function __construct()
    {
        $this->goods = DB::table(DB::raw('app.supplier_goods()'))->get()->keyBy('id');
    }

    /** @return object{old: int, today: int, total: int} */
    public function payable(): object
    {
        return array_values(LedgerService::payables())[0] ?? (object) ['old' => 0, 'today' => 0, 'total' => 0];
    }

    /** Goods taken today, and goods handed back today. */
    public function today(): object
    {
        $rows = DB::table('supplier_ledger')->where('entry_date', now()->toDateString())->where('type', '<>', 'paid')->orderBy('id')->get()->groupBy(self::kind(...));

        return (object) [
            'taken' => $this->lines($rows['taken'] ?? collect()),
            'returned' => $this->lines($rows['returned'] ?? collect()),
            'total' => (int) $rows->flatten(1)->sum('amount'),
        ];
    }

    /** One entry per day, newest first, with what was owed when that day ended. */
    public function days(): LengthAwarePaginator
    {
        $days = DB::table('supplier_ledger')->select('entry_date')->groupBy('entry_date')->orderByDesc('entry_date')->paginate(self::DAYS_PER_PAGE);
        if ($days->isEmpty()) {
            return $days;
        }
        $dates = $days->pluck('entry_date');
        $rows = DB::table('supplier_ledger')->whereIn('entry_date', $dates)->orderByDesc('id')->get()->groupBy('entry_date');
        $balance = (int) DB::table('supplier_ledger')->where('entry_date', '<=', $dates->first())->sum('amount');

        return $days->through(function ($day) use ($rows, &$balance) {
            $end = $balance;
            $balance -= $rows[$day->entry_date]->sum('amount');

            return (object) ['date' => $day->entry_date, 'balance' => $end, 'rows' => $this->rows($rows[$day->entry_date])];
        });
    }

    /** Products the partner buys from this supplier now. */
    public function products(): Collection
    {
        $costs = DB::table('supplier_products')->pluck('cost_price', 'product_id');

        return $this->goods->where('active', true)->whereIn('id', $costs->keys())->sortBy('id')
            ->each(fn ($product) => $product->cost = $costs[$product->id])->values();
    }

    /** Taken and returned goods are one row each; every payment is its own. */
    private function rows(Collection $rows): Collection
    {
        return $rows->groupBy(fn ($r) => $r->type === 'paid' ? "paid$r->id" : self::kind($r))->map(function (Collection $group) {
            $kind = self::kind($group[0]);

            return (object) [
                'kind' => $kind, 'amount' => (int) $group->sum('amount'),
                'text' => $kind === 'paid' ? $group[0]->note : $this->lines($group->reverse())->map(fn ($l) => $l->name.' '.t('count', ['n' => $l->quantity]))->implode(', '),
            ];
        })->reject(fn ($row) => $row->amount === 0)->values();
    }

    private function lines(Collection $rows): Collection
    {
        return $rows->groupBy('product_id')->map(function (Collection $group, int $product) {
            $prices = $group->where('type', 'collected')->map(fn ($r) => intdiv($r->amount, $r->quantity))->unique();

            return (object) [
                'name' => $this->goods[$product]->name, 'unit' => $this->goods[$product]->unit, 'photo' => $this->goods[$product]->photo,
                'quantity' => $group->sum(LedgerService::units(...)), 'amount' => abs($group->sum('amount')),
                'price' => $prices->count() === 1 ? $prices->first() : null, // the price may change during the day
            ];
        })->reject(fn ($line) => $line->quantity === 0)->values();
    }

    private static function kind($row): string
    {
        return LedgerService::SUPPLIER_KINDS[$row->type];
    }
}
