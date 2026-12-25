<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\Order;
use App\Models\Product;
use App\Models\Slot;
use App\Services\OrderService;
use App\Services\Slots;
use App\Support\Input;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    public const STATUSES = ['new', 'confirmed', 'dispatched', 'out_for_delivery', 'delivered', 'partially_delivered', 'cancelled'];

    public function index(Request $request)
    {
        $query = Order::query();
        $day = ['today' => 0, 'tomorrow' => 1, 'yesterday' => -1][$request->query('day')] ?? null;
        if ($day !== null) {
            $query->whereDate('delivery_date', now()->addDays($day)->toDateString());
        }
        if ($request->integer('area')) {
            $query->where('area_id', $request->integer('area'));
        }
        if ($request->integer('slot')) {
            $query->where('slot_id', $request->integer('slot'));
        }
        if ($search = trim((string) $request->query('q'))) {
            $phone = Input::phone($search);
            $query->where(fn ($q) => $q
                ->whereLike('name', '%'.addcslashes($search, '%_\\').'%')
                ->when($phone !== '', fn ($q) => $q->orWhereLike('phone', "%$phone%"))
                ->when(ctype_digit($search) && strlen($search) < 9, fn ($q) => $q->orWhere('number', (int) $search)));
        }

        $counts = (clone $query)->toBase()->groupBy('status')->select('status', DB::raw('count(*) as n'))->pluck('n', 'status');
        $status = in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : null;

        $orders = $query->when($status, fn ($q) => $q->where('status', $status))
            ->select('orders.*')->withDues()->with('items', 'area')
            ->orderByRaw("array_position(ARRAY['new', 'confirmed', 'dispatched', 'out_for_delivery'], status::text) NULLS LAST")
            ->orderByDesc('number')
            ->paginate(50)->withQueryString();

        return view('partner.orders.index', [
            'orders' => $orders,
            'counts' => $counts,
            'status' => $status,
            'areas' => Area::orderBy('id')->get(),
            'slots' => Slot::orderBy('starts_at')->get(),
            'filtered' => $request->hasAny(['day', 'area', 'slot', 'q']),
        ]);
    }

    public function show(int $id, Slots $slots)
    {
        $order = Order::select('orders.*')->withDues()->with('items.product', 'area', 'customer.area')->findOrFail($id);

        return view('partner.orders.show', [
            'order' => $order,
            'slots' => $slots->forOffice(),
            'products' => $order->isEditable() ? $this->catalogue() : [],
            'freeMin' => auth()->user()->partner->free_delivery_min,
        ]);
    }

    public function create(Slots $slots)
    {
        return view('partner.orders.create', [
            'products' => $this->catalogue(),
            'slots' => $slots->forOffice(),
            'areas' => Area::orderBy('id')->get(),
            'freeMin' => auth()->user()->partner->free_delivery_min,
        ]);
    }

    public function store(Request $request, OrderService $orders)
    {
        $new = $request->boolean('new_customer');
        $this->check($request, [
            'phone' => ['required', $this->phoneRule()],
            'slot' => ['required', 'string'],
            'seen_total' => ['required', 'integer'],
            ...$this->itemRules(),
            ...($new ? CustomerController::rules() : []),
        ]);

        $id = $orders->addPhoneOrder((string) $request->input('_key'), [
            'phone' => Input::phone($request->phone),
            'slot' => $request->slot,
            'items' => $this->items($request),
            'seen_total' => $request->integer('seen_total'),
            'customer' => $new ? $request->only('name', 'area_id', 'address', 'landmark') : null,
        ]);

        return $this->done(t('orders.saved'), route('orders.show', $id));
    }

    public function update(Request $request, int $id, OrderService $orders)
    {
        $this->check($request, ['seen_total' => ['required', 'integer'], ...$this->itemRules()]);
        $confirm = $request->boolean('confirm');
        $orders->update($id, (string) $request->input('_key'), $this->items($request), $request->integer('seen_total'), $confirm);

        return $this->done(t($confirm ? 'orders.confirmed' : 'orders.changes_saved'), route('orders.show', $id));
    }

    public function cancel(Request $request, int $id, OrderService $orders)
    {
        $orders->cancel($id, (string) $request->input('_key'));

        return $this->done(t('orders.cancelled'), route('orders.show', $id));
    }

    public function slot(Request $request, int $id, OrderService $orders)
    {
        $this->check($request, ['slot' => ['required', 'string']]);
        $orders->changeSlot($id, (string) $request->input('_key'), $request->slot);

        return $this->done(t('orders.slot_saved'), route('orders.show', $id));
    }

    public function saveAddress(Request $request, int $id, OrderService $orders)
    {
        $orders->saveAddressToCustomer($id, (string) $request->input('_key'));

        return $this->done(t('orders.address_saved'), route('orders.show', $id));
    }

    private function itemRules(): array
    {
        return [
            'items' => ['required', 'array', 'max:200'],
            'items.*' => ['integer', 'min:0', 'max:9999'],
        ];
    }

    /** @return array<int, int> */
    private function items(Request $request): array
    {
        return array_map(intval(...), $request->input('items'));
    }

    /** What the order form needs. Selling prices only: staff use this too. */
    private function catalogue(): array
    {
        return Product::where('active', true)->orderBy('name')->get()
            ->map(fn (Product $p) => ['id' => $p->id, 'name' => $p->name, 'unit' => $p->unit, 'price' => $p->selling_price, 'photo' => $p->photoUrl()])
            ->all();
    }
}
