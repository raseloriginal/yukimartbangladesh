<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Models\CollectionPoint;
use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\Order;
use App\Services\LedgerService;
use App\Support\Input;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What customers owe, and what suppliers are owed. Partner only. */
class MoneyController extends Controller
{
    private const HISTORY = 400;

    public function dues(Request $request, ?int $id = null)
    {
        $search = trim((string) $request->query('q'));
        $phone = Input::phone($search);
        $perOrder = CustomerLedger::groupBy('customer_id', 'order_id')->selectRaw('customer_id, sum(amount) AS due, min(entry_date) AS since');
        $owing = DB::query()->fromSub($perOrder, 'o')->groupBy('customer_id')->havingRaw('sum(due) > 0')
            ->selectRaw('customer_id, sum(due) AS due, min(since) FILTER (WHERE due > 0) AS since');
        $customers = Customer::with('area')->joinSub($owing, 'd', 'd.customer_id', '=', 'customers.id')
            ->select('customers.*', 'd.due', 'd.since')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereLike('name', '%'.addcslashes($search, '%_\\').'%')
                ->when($phone !== '', fn ($q) => $q->orWhereLike('phone', "%$phone%"))))
            ->orderBy('d.since')->orderBy('customers.id')->paginate(50)->withQueryString();

        return view('partner.dues', [
            'customers' => $customers, 'listOnly' => $id === null,
            'total' => (int) CustomerLedger::sum('amount'), 'people' => DB::query()->fromSub($owing, 'x')->count(),
            'chosen' => $chosen = $id ? Customer::with('area')->withSum('ledger as due', 'amount')->findOrFail($id)
                : $customers->first(),
            'history' => $chosen ? $this->customerHistory($chosen->id) : collect(),
        ]);
    }

    public function receive(Request $request, int $id, LedgerService $ledger)
    {
        $this->check($request, $this->paymentRules());
        $ledger->receiveFromCustomer($id, (string) $request->input('_key'), Input::taka($request->amount), $request->date, $request->note);

        return $this->done(t('dues.received', ['amount' => taka(Input::taka($request->amount))]), route('dues.show', $id));
    }

    public function payables(?int $id = null)
    {
        $payables = LedgerService::payables();
        $suppliers = CollectionPoint::where('kind', 'supplier')->orderBy('id')->get()
            ->filter(fn ($s) => $s->active || isset($payables[$s->id]))->values();
        $chosen = $id ? $suppliers->firstWhere('id', $id) ?? abort(404) : $suppliers->first();

        return view('partner.payables', [
            'suppliers' => $suppliers, 'payables' => $payables, 'listOnly' => $id === null, 'chosen' => $chosen,
            'today' => $this->todaysGoods(), 'history' => $chosen ? $this->supplierHistory($chosen->id, $payables[$chosen->id]->total ?? 0) : collect(),
        ]);
    }

    public function pay(Request $request, int $id, LedgerService $ledger)
    {
        $this->check($request, $this->paymentRules());
        $ledger->paySupplier($id, (string) $request->input('_key'), Input::taka($request->amount), $request->date, $request->note);

        return $this->done(t('payables.paid', ['amount' => taka(Input::taka($request->amount))]), route('payables.show', $id));
    }

    private function paymentRules(): array
    {
        return ['amount' => ['required', $this->takaRule()], 'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'note' => ['nullable', 'string', 'max:300']];
    }

    /**
     * Newest first. Each delivered order is one row (its amount and what was paid for it at the door);
     * money that cleared an older due is its own row. "due" is what was owed after that row.
     */
    private function customerHistory(int $customer): Collection
    {
        $rows = CustomerLedger::where('customer_id', $customer)->orderBy('id')->get();
        $numbers = Order::where('customer_id', $customer)->pluck('number', 'id');
        $list = Order::where('customer_id', $customer)->whereNotNull('final_total')->orderByDesc('id')->limit(self::HISTORY)->get()->map(function (Order $order) use ($rows) {
            $unpaid = $rows->where('order_id', $order->id)->filter(fn ($r) => $r->type === 'order_due' || ($r->type === 'correction' && $r->door_order_id === $order->id))->sum('amount');

            return (object) ['at' => $order->finished_at ?? $order->created_at, 'date' => $order->finished_at ?? $order->delivery_date, 'what' => t('orders.number', ['n' => $order->number]),
                'note' => null, 'order' => $order->final_total, 'paid' => $order->final_total - $unpaid, 'url' => route('orders.show', $order->id)];
        });
        $payments = $rows->reject(fn ($r) => $r->type === 'order_due' || ($r->type === 'correction' && $r->door_order_id === $r->order_id))
            ->groupBy(fn ($r) => $r->door_order_id ? 'door'.$r->door_order_id : 'at'.$r->created_at.$r->entry_date)
            ->map(fn (Collection $group) => (object) [
                'at' => $group->first()->created_at, 'date' => $group->first()->entry_date,
                'what' => $group->first()->door_order_id ? t('dues.at_door', ['n' => $numbers[$group->first()->door_order_id]]) : t('dues.received_row'),
                'note' => $group->first()->note, 'order' => null, 'paid' => -$group->sum('amount'), 'url' => null,
            ])->reject(fn ($r) => $r->paid === 0);
        $due = 0;

        return $list->toBase()->merge($payments->values())->sortBy(fn ($r) => $r->at->getTimestamp() * 2 + ($r->order === null ? 1 : 0))->values()
            ->each(function ($r) use (&$due) {
                $due += ($r->order ?? 0) - $r->paid;
                $r->due = $due;
            })->reverse()->values();
    }

    private function goodsRows()
    {
        return DB::table('supplier_ledger as l')->leftJoin('products as p', 'p.id', '=', 'l.product_id')
            ->select('l.*', 'p.name as product')->orderByDesc('l.id');
    }

    /** Point id => "চাল 10টি, তেল 3টি নেওয়া" */
    private function todaysGoods(): Collection
    {
        return $this->goodsRows()->where('entry_date', now()->toDateString())->whereIn('type', ['collected', 'handed_back', 'returned', 'correction'])->get()
            ->groupBy('point_id')->map(fn ($rows) => collect(['taken' => ['collected', 'handed_back'], 'returned' => ['returned', 'correction']])
            ->map(fn ($types, $label) => [$label, self::goodsLabel($rows->whereIn('type', $types))])
            ->filter(fn ($pair) => $pair[1] !== '')->map(fn ($pair) => t('payables.goods_'.$pair[0], ['goods' => $pair[1]]))->implode(', '));
    }

    private static function units($row): int
    {
        return in_array($row->type, ['handed_back', 'correction'], true) ? -$row->quantity : $row->quantity;
    }

    private static function goodsLabel(Collection $rows, bool $money = false): string
    {
        return $rows->groupBy('product')->map(fn ($r, $name) => [$name, $r->sum(self::units(...)), abs($r->sum('amount'))])->filter(fn ($r) => $r[1] !== 0)
            ->map(fn ($r) => $r[0].' '.t('count', ['n' => $r[1]]).($money ? ' '.taka($r[2]) : ''))->reverse()->implode(', ');
    }

    /** Newest first, one row per trip and kind. The balance is counted back from what is owed now. */
    private function supplierHistory(int $point, int $total): Collection
    {
        $kind = fn ($r) => ['collected' => 'taken', 'handed_back' => 'taken', 'returned' => 'returned', 'correction' => 'returned', 'paid' => 'paid'][$r->type];
        $balance = $total;

        return $this->goodsRows()->where('point_id', $point)->limit(self::HISTORY)->get()
            ->groupBy(fn ($r) => $r->type === 'paid' ? "paid$r->id" : $kind($r).$r->trip_id.$r->entry_date)
            ->map(fn (Collection $rows) => (object) [
                'date' => $rows[0]->entry_date, 'kind' => $kind($rows[0]), 'amount' => (int) $rows->sum('amount'), 'note' => $rows[0]->note,
                'goods' => $rows[0]->type === 'paid' ? '' : self::goodsLabel($rows, true),
            ])->reject(fn ($r) => $r->amount === 0)->values()
            ->each(function ($r) use (&$balance) {
                $r->balance = $balance;
                $balance -= $r->amount;
            });
    }
}
