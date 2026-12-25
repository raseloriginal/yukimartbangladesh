<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\Order;
use App\Models\Slot;
use App\Models\Trip;
use App\Models\User;
use App\Services\LedgerService;
use App\Services\SettlementService;
use App\Services\Slots;
use App\Services\TripService;
use App\Services\TripTotals;
use App\Support\Input;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TripController extends Controller
{
    /** P4. Staff use this page too. */
    public function dispatchForm(Request $request)
    {
        $waiting = Order::where('status', 'confirmed')->groupBy('delivery_date', 'slot_id', 'area_id')
            ->toBase()->selectRaw('delivery_date::text AS date, slot_id, area_id, count(*) AS n')->get();

        // Today and tomorrow, and any earlier day that still has confirmed orders.
        $days = $waiting->pluck('date')->merge([now()->toDateString(), now()->addDay()->toDateString()])->unique()->sort()->values();
        $slots = Slot::orderBy('starts_at')->get()->filter(fn (Slot $s) => $s->active || $waiting->contains('slot_id', $s->id))->values();
        $areas = Area::orderBy('id')->get();

        $chosen = $waiting->sortBy(['date', 'slot_id'])->first();
        $date = $days->contains($request->query('date')) ? $request->query('date') : ($chosen->date ?? $days->first());
        $slot = $slots->firstWhere('id', $request->integer('slot'))
            ?? $slots->firstWhere('id', $waiting->where('date', $date)->first()?->slot_id) ?? $slots->first();
        $counts = $waiting->where('date', $date)->where('slot_id', $slot?->id)->pluck('n', 'area_id');
        $chosen = $areas->whereIn('id', array_map(intval(...), explode(',', (string) $request->query('areas'))))->values();
        if ($chosen->isEmpty()) {
            $chosen = collect([$areas->firstWhere('id', $counts->keys()->first()) ?? $areas->first()])->filter();
        }

        return view('partner.dispatch', [
            'days' => $days, 'slots' => $slots, 'areas' => $areas, 'date' => $date, 'slot' => $slot, 'chosen' => $chosen, 'counts' => $counts,
            'orders' => $chosen->isNotEmpty() && $slot ? TripService::waiting($date, $slot->id)->whereIn('area_id', $chosen->pluck('id'))->with('items', 'area')->orderBy('area_id')->orderBy('number')->get() : collect(),
            'closesAt' => $slot ? app(Slots::class)->openForCustomersUntil($slot, $date) : null,
            'men' => User::where('role', 'delivery_man')->where('active', true)->orderBy('id')->get(),
            'busy' => Trip::where('stage', '<>', 'closed')->groupBy('delivery_man_id')->selectRaw('delivery_man_id, count(*) as n')->pluck('n', 'delivery_man_id'),
        ]);
    }

    public function dispatch(Request $request, TripService $trips)
    {
        $this->check($request, [
            'date' => ['required', 'date_format:Y-m-d'], 'slot_id' => ['required', 'integer'], 'area_ids' => ['required', 'array', 'max:100'], 'area_ids.*' => ['integer'],
            'delivery_man_id' => ['required', 'integer'], 'opening_cash' => ['required', $this->takaRule(0)],
            'seen_count' => ['required', 'integer'], 'seen_total' => ['required', 'integer'],
        ]);
        $trips->dispatch((string) $request->input('_key'), [
            'date' => $request->date, 'slot_id' => $request->integer('slot_id'), 'area_ids' => collect($request->area_ids)->map(intval(...))->unique()->sort()->values()->all(),
            'delivery_man_id' => $request->integer('delivery_man_id'), 'opening_cash' => Input::taka($request->opening_cash),
            'seen_count' => $request->integer('seen_count'), 'seen_total' => $request->integer('seen_total'),
        ]);

        return $this->done(t('dispatch.sent'), route($request->user()->isPartner() ? 'trips' : 'dispatch'));
    }

    public function index()
    {
        $open = Trip::with('man', 'settlement')->where('stage', '<>', 'closed')->orderBy('delivery_date')->orderBy('id')->get();

        return view('partner.trips', [
            'open' => $open->map(fn (Trip $trip) => ['trip' => $trip, 'totals' => TripTotals::of($trip)]),
            'past' => Trip::with('man', 'settlement')->withCount('orders')->where('stage', 'closed')->orderByDesc('id')->paginate(30),
        ]);
    }

    public function addCash(Request $request, int $id, TripService $trips)
    {
        $this->check($request, ['amount' => ['required', $this->takaRule()]]);
        $trips->addCash($id, (string) $request->input('_key'), Input::taka($request->amount));

        return $this->done(t('trips.cash_added'), route('trips'));
    }

    /** P6, for a settlement waiting for the partner and for a closed trip. */
    public function show(int $id)
    {
        $trip = Trip::with('man', 'settlement', 'settlementEvents')->findOrFail($id);
        if (! in_array($trip->stage, ['submitted', 'closed'], true)) {
            return redirect()->route('trips');
        }

        return view('partner.settlement', [
            'trip' => $trip, 'totals' => TripTotals::of($trip), 'cash' => $trip->cashEntries(),
            'orders' => $trip->orders()->with('items')->get(),
            'payments' => DB::table('order_payments')->where('trip_id', $id)->groupBy('order_id')
                ->selectRaw('order_id, sum(amount) AS amount, sum(for_order) AS for_order, sum(for_old_due) AS for_old_due')->get()->keyBy('order_id'),
            'outside' => DB::table('outside_purchases as o')->join('products as p', 'p.id', '=', 'o.product_id')->where('o.trip_id', $id)
                ->groupBy('p.id', 'p.name', 'p.unit')->selectRaw('p.name, p.unit, sum(o.quantity) AS quantity, sum(o.total_paid) AS paid')->get(),
            'returns' => DB::table('returns as r')->join('products as p', 'p.id', '=', 'r.product_id')->leftJoin('collection_points as c', 'c.id', '=', 'r.point_id')
                ->where('r.trip_id', $id)->groupBy('c.id', 'c.name', 'p.id', 'p.name', 'p.unit', 'r.outside')->havingRaw('sum(r.quantity) <> 0')
                ->selectRaw('c.name AS place, p.name, p.unit, r.outside, sum(r.quantity) AS quantity')->get(),
            'extra' => DB::table('extra_cash_ledger')->where('trip_id', $id)->orderBy('id')->get(),
        ]);
    }

    public function confirm(Request $request, int $id, SettlementService $settlements)
    {
        $this->check($request, ['seen_payable' => ['required', 'integer'], 'seen_cash' => ['required', 'integer']]);
        $settlements->confirm($id, (string) $request->input('_key'), $request->integer('seen_payable'), $request->integer('seen_cash'));

        return $this->done(t('review.confirmed'), route('trips.show', $id));
    }

    public function decline(Request $request, int $id, SettlementService $settlements)
    {
        $this->check($request, ['note' => ['required', 'string', 'max:300']]);
        $settlements->decline($id, (string) $request->input('_key'), $request->note);

        return $this->done(t('review.declined'), route('trips'));
    }

    public function correctExtra(Request $request, int $id, LedgerService $ledger)
    {
        $this->check($request, ['amount' => ['required', $this->takaRule()], 'note' => ['required', 'string', 'max:300']]);
        $ledger->correctExtraCash($id, (string) $request->input('_key'), Input::taka($request->amount), $request->note);

        return $this->done(t('review.extra_saved'), route('trips.show', $id));
    }
}
