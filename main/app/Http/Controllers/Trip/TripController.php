<?php

namespace App\Http\Controllers\Trip;

use App\Http\Controllers\Controller;
use App\Models\CollectionPoint;
use App\Models\Lot;
use App\Models\Order;
use App\Models\Product;
use App\Models\Trip;
use App\Services\DeliveryService;
use App\Services\Packets;
use App\Services\SettlementService;
use App\Services\TripGoods;
use App\Services\TripProduct;
use App\Services\TripService;
use App\Services\TripTotals;
use App\Support\Input;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The delivery man's pages, D1 to D12. Row Level Security limits everything to his own open trips. */
class TripController extends Controller
{
    public function __construct(private TripService $trips, private DeliveryService $deliveries) {}

    public function mine()
    {
        return view('trip.mine', [
            'trips' => Trip::with('settlement')->where('stage', '<>', 'closed')->withCount('orders')->orderBy('delivery_date')->orderBy('slot_starts_at')->get(),
        ]);
    }

    /** D2 and D3 */
    public function collect(int $id)
    {
        $trip = $this->open($id, 'collecting');
        $goods = TripGoods::of($trip);
        $costs = DB::table('supplier_products')->whereIn('product_id', $goods->keys())->get();
        $lots = Lot::whereIn('product_id', $goods->keys())->where('remaining', '>', 0)->orderBy('bought_on')->orderBy('id')->get();
        $points = CollectionPoint::orderByDesc('kind')->orderBy('id')->get()->map(function (CollectionPoint $point) use ($goods, $costs, $lots) {
            $rows = $goods->map(function (TripProduct $g) use ($point, $costs, $lots) {
                $saved = $g->got[$point->id] ?? 0;
                $stock = $lots->where('point_id', $point->id)->where('product_id', $g->id)->values();
                $price = $point->kind === 'own_store' ? ($stock->isEmpty() ? null : intdiv($stock[0]->remaining_cost, $stock[0]->remaining))
                    : $costs->where('point_id', $point->id)->firstWhere('product_id', $g->id)?->cost_price;
                $room = ! $point->active || $price === null ? 0 : ($point->kind === 'own_store' ? min($g->remaining(), $stock->sum('remaining')) : $g->remaining());

                return $saved || $room ? (object) [
                    'id' => $g->id, 'saved' => $saved, 'savedCost' => $g->cost[$point->id] ?? 0, 'price' => $price, 'room' => $room, 'extra' => min($saved, $g->leftover()),
                    'lots' => $point->kind === 'own_store' ? $stock->map->only('remaining', 'remaining_cost') : null,
                ] : null;
            })->filter();

            return $rows->isEmpty() ? null : (object) ['point' => $point, 'rows' => $rows, 'needed' => $rows->contains(fn ($r) => $r->room > 0), 'extra' => $rows->contains(fn ($r) => $r->extra > 0)];
        })->filter()->values();

        return view('trip.collect', ['trip' => $trip, 'goods' => $goods, 'points' => $points, 'products' => $this->products($goods), 'packets' => Packets::of($trip)]);
    }

    public function saveCollected(Request $request, int $id, int $point)
    {
        $this->check($request, [
            'quantity' => ['required', 'array'], 'quantity.*' => ['required', 'integer', 'min:0', 'max:99999'],
            'before' => ['required', 'array'], 'before.*' => ['integer'], 'price' => ['array'], 'price.*' => ['nullable', 'integer'],
        ]);
        $this->trips->collect($id, $point, (string) $request->input('_key'), ...array_map(self::ints(...), [$request->quantity, $request->before, $request->input('price', [])]));

        return $this->done(t('collect.saved'), route('trip.collect', $id));
    }

    /** D4 */
    public function outside(int $id)
    {
        $trip = $this->open($id, 'collecting');
        $goods = TripGoods::of($trip)->filter(fn (TripProduct $g) => $g->remaining());
        if ($goods->isEmpty()) {
            return redirect()->route('trip.collect', $id);
        }

        return view('trip.outside', ['trip' => $trip, 'goods' => $goods, 'products' => $this->products($goods)]);
    }

    public function saveOutside(Request $request, int $id)
    {
        $this->check($request, ['product_id' => ['required', 'integer'], 'seen_quantity' => ['required', 'array'], 'paid' => ['required', $this->takaRule()]]);
        $this->trips->buyOutside($id, (string) $request->input('_key'), $request->integer('product_id'),
            (int) $request->input("seen_quantity.{$request->product_id}"), Input::taka($request->paid));

        return $this->done(t('outside.saved'), route('trip.collect', $id));
    }

    public function correctOutside(Request $request, int $id, int $product)
    {
        $this->check($request, ['paid' => ['required', $this->takaRule()]]);
        $this->trips->correctOutside($id, (string) $request->input('_key'), $product, Input::taka($request->paid));

        return $this->done(t('outside.saved'), Trip::findOrFail($id)->stage === 'collecting' ? route('trip.collected', $id) : route('trip.settlement', $id));
    }

    /** D5 */
    public function collected(int $id)
    {
        $trip = $this->open($id, 'collecting');
        $goods = TripGoods::of($trip);

        return view('trip.collected', ['trip' => $trip, 'goods' => $goods, 'products' => $this->products($goods),
            'points' => CollectionPoint::orderBy('id')->get()->filter(fn ($p) => $goods->contains(fn ($g) => isset($g->got[$p->id])))]);
    }

    public function complete(Request $request, int $id)
    {
        $this->trips->complete($id, (string) $request->input('_key'));

        return $this->done(t('collected.done'), route('trip.deliveries', $id));
    }

    /** D6 */
    public function deliveries(int $id)
    {
        $trip = $this->open($id, 'delivering');
        $orders = $trip->orders()->select('orders.*')->withDues()->with('items', 'area')->get();

        return view('trip.deliveries', ['trip' => $trip, 'left' => $orders->where('status', 'out_for_delivery')->values(),
            'finished' => $orders->where('status', '<>', 'out_for_delivery')->values(), 'returnsDone' => TripGoods::of($trip)->every->returnsDone()]);
    }

    /** D7 and D8, and the finished order with its payment. */
    public function order(int $id, int $order)
    {
        $trip = $this->open($id, 'delivering');
        $order = $this->findOrder($trip, $order);

        // Product id => the number written on this order's packet.
        $packets = Packets::of($trip)->map(fn ($rows) => $rows->firstWhere('order_id', $order->id)?->no)->filter();

        return view('trip.order', ['trip' => $trip, 'order' => $order, 'packets' => $packets, 'ask' => DeliveryService::toCollect($order),
            'paid' => (int) DB::table('order_payments')->where('order_id', $order->id)->sum('amount')]);
    }

    public function less(int $id, int $order)
    {
        return $this->doorPage($id, $order, 'trip.less');
    }

    public function cancelPage(int $id, int $order)
    {
        return $this->doorPage($id, $order, 'trip.cancel');
    }

    private function doorPage(int $id, int $orderId, string $view)
    {
        $trip = $this->open($id, 'delivering');
        $order = $this->findOrder($trip, $orderId);

        return $order->status === 'out_for_delivery' ? view($view, ['trip' => $trip, 'order' => $order, 'ask' => DeliveryService::toCollect($order)])
            : redirect()->route('trip.order', [$id, $orderId]);
    }

    public function deliver(Request $request, int $id, int $order)
    {
        $this->check($request, ['paid' => ['required', $this->takaRule(0)], 'seen_total' => ['required', 'integer'],
            'taken' => ['array'], 'taken.*' => ['required', 'integer', 'min:0', 'max:99999']]);
        $this->deliveries->deliver($id, $order, (string) $request->input('_key'), $request->has('taken') ? self::ints($request->taken) : null,
            Input::taka($request->paid), $request->integer('seen_total'));

        return $this->done(t('door.delivered'), route('trip.deliveries', $id));
    }

    public function correctPayment(Request $request, int $id, int $order)
    {
        $this->check($request, ['paid' => ['required', $this->takaRule(0)], 'seen_total' => ['required', 'integer']]);
        $this->deliveries->correctPayment($id, $order, (string) $request->input('_key'), Input::taka($request->paid), $request->integer('seen_total'));

        return $this->done(t('door.payment_corrected'), route('trip.order', [$id, $order]));
    }

    public function cancel(Request $request, int $id, int $order)
    {
        $this->check($request, ['reason' => ['required', 'in:'.implode(',', DeliveryService::CANCEL_REASONS)]]);
        $this->deliveries->cancel($id, $order, (string) $request->input('_key'), t('door.reasons.'.$request->reason));

        return $this->done(t('door.cancelled'), route('trip.deliveries', $id));
    }

    public function saveLocation(Request $request, int $id, int $order)
    {
        $this->check($request, ['lat' => ['required', 'numeric', 'between:-90,90'], 'lng' => ['required', 'numeric', 'between:-180,180']]);
        $this->deliveries->saveLocation($id, $order, (float) $request->lat, (float) $request->lng);

        return $this->done(t('door.location_saved'), route('trip.order', [$id, $order]));
    }

    /** D10 */
    public function returns(int $id)
    {
        $trip = $this->open($id, 'delivering');
        $goods = TripGoods::of($trip)->filter(fn (TripProduct $g) => $g->leftover() || $g->returned || $g->outsideReturned);
        if ($goods->isEmpty()) {
            return redirect()->route('trip.deliveries', $id);
        }
        $points = CollectionPoint::orderBy('id')->get();

        return view('trip.returns', ['trip' => $trip, 'goods' => $goods, 'products' => $this->products($goods), 'points' => $points->keyBy('id'),
            'stores' => $points->where('kind', 'own_store')->where('active', true)->values(), 'why' => $this->whyLeft($trip)]);
    }

    public function saveReturns(Request $request, int $id)
    {
        $this->check($request, ['seen' => ['required', 'array'], 'seen.*' => ['integer'], 'quantity' => ['array'], 'quantity.*' => ['array'],
            'quantity.*.*' => ['required', 'integer', 'min:0', 'max:99999'], 'store' => ['nullable', 'integer']]);
        $this->deliveries->saveReturns($id, (string) $request->input('_key'), array_map(self::ints(...), $request->input('quantity', [])),
            self::ints($request->seen), $request->integer('store') ?: null);

        return $this->done(t('returns.saved'), route('trip.deliveries', $id));
    }

    /** D11 and D12 */
    public function settlement(int $id)
    {
        $trip = $this->open($id, 'delivering', 'submitted');
        $totals = TripTotals::of($trip);
        $goods = TripGoods::of($trip);
        if ($trip->stage === 'delivering' && ($totals->finished < $totals->orders || ! $goods->every->returnsDone())) {
            return redirect()->route($totals->finished < $totals->orders ? 'trip.deliveries' : 'trip.returns', $id);
        }
        $declined = $trip->settlement?->status === 'declined' && ! request()->boolean('edit');

        return view($trip->stage === 'submitted' || $declined ? 'trip.settlement-sent' : 'trip.settlement', [
            'trip' => $trip, 'totals' => $totals, 'settlement' => $trip->settlement,
            'last' => $trip->settlementEvents->last(), 'bought' => $goods->filter(fn ($g) => $g->outside), 'products' => $this->products($goods),
        ]);
    }

    public function submit(Request $request, int $id, SettlementService $settlements)
    {
        $request->merge(['other' => trim((string) $request->other) === '' ? '0' : $request->other]);
        $this->check($request, ['other' => [$this->takaRule(0)], 'cash' => ['required', $this->takaRule(0)], 'seen_payable' => ['required', 'integer'],
            'why' => [Input::taka($request->other) ? 'required' : 'nullable', 'string', 'max:200']]);
        $settlements->submit($id, (string) $request->input('_key'), Input::taka($request->other), $request->why, Input::taka($request->cash), $request->integer('seen_payable'));

        return $this->done(t('settle.sent'), route('trip.settlement', $id));
    }

    public function withdraw(Request $request, int $id, SettlementService $settlements)
    {
        $settlements->withdraw($id, (string) $request->input('_key'));

        return $this->done(t('settle.withdrawn'), route('trip.settlement', $id));
    }

    /** His own trip, on the page that fits its stage. Otherwise go to the page that does. */
    private function open(int $id, string ...$stages): Trip
    {
        $trip = Trip::with('settlement')->findOrFail($id);
        if (! in_array($trip->stage, $stages, true)) {
            if ($trip->stage === 'closed') {
                session()->flash('ok', t('settle.closed'));
            }
            throw new HttpResponseException(redirect($trip->nextPage()));
        }

        return $trip;
    }

    private function findOrder(Trip $trip, int $id): Order
    {
        return $trip->orders()->select('orders.*')->withDues()->with('items.product', 'customer', 'area')->findOrFail($id);
    }

    private function products(Collection $goods): Collection
    {
        return Product::findMany($goods->keys())->keyBy('id');
    }

    /** Product id => "রুবেল মিয়ার বাতিল অর্ডার" */
    private function whyLeft(Trip $trip): Collection
    {
        return DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')->where('o.trip_id', $trip->id)
            ->where(fn ($q) => $q->where('o.status', 'cancelled')->orWhereColumn('i.taken', '<', 'i.quantity'))
            ->orderBy('o.id')->get(['i.product_id', 'o.name', 'o.status'])->groupBy('product_id')
            ->map(fn ($rows) => $rows->map(fn ($r) => t($r->status === 'cancelled' ? 'returns.cancelled_of' : 'returns.less_of', ['name' => $r->name]))->implode(', '));
    }

    /** @return array<int, ?int> */
    private static function ints(array $values): array
    {
        return array_map(fn ($v) => $v === null || $v === '' ? null : (int) $v, $values);
    }
}
