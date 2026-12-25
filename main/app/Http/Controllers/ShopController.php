<?php

namespace App\Http\Controllers;

use App\Models\Catalogue;
use App\Models\Category;
use App\Services\ShopService;
use App\Services\Slots;
use App\Support\Input;
use Illuminate\Http\Request;

/**
 * The customer website: one shop that shows every product. The area the customer lives in decides which
 * partner serves them, and so the prices, the times and the delivery cost. There are no accounts.
 */
class ShopController extends Controller
{
    public function __construct(private ShopService $service, private Slots $slots) {}

    public function home()
    {
        $products = $this->products();

        return view('shop.home', [
            'products' => $products,
            'categories' => Category::whereIn('id', $products->pluck('category_id'))->orderBy('id')->get()
                ->each(fn ($c) => $c->picture = $products->where('category_id', $c->id)->first(fn ($p) => $p->photo) ?? $products->firstWhere('category_id', $c->id)),
            'boundaries' => $this->service->boundaries(),
            ...$this->config($products),
        ]);
    }

    public function bag()
    {
        return view('shop.bag', $this->config($this->products()));
    }

    public function checkout()
    {
        return view('shop.checkout', $this->config($this->products()));
    }

    /** "লাগান": shows the discount before the order is placed. It is checked again with the order. */
    public function coupon(Request $request)
    {
        $this->check($request, ['coupon' => ['required', 'string', 'max:30'], 'area_id' => ['required', 'integer', 'min:1'], ...$this->itemRules()]);
        $area = $this->service->area($request->integer('area_id'));

        return response()->json(['coupon' => $this->service->coupon($area->id, $request->coupon, $this->service->lines($this->items($request), $area->partner_id))]);
    }

    /** area_id 0 is "my area is not in the list": the customer writes where they live, and the admin gets the order. */
    public function place(Request $request)
    {
        $served = (string) $request->input('area_id') !== '0';
        $this->check($request, [
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', $this->phoneRule()],
            'area_id' => ['required', 'integer', 'min:0'],
            'area_name' => $served ? [] : ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'max:300'],
            'landmark' => ['required', 'string', 'max:300'],
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
            'slot' => $served ? ['required', 'string'] : [],
            'coupon' => ['nullable', 'string', 'max:30'],
            'seen_total' => ['required', 'integer'],
            ...$this->itemRules(),
        ]);
        $key = (string) $request->input('_key');
        $already = $this->service->place($key, [
            ...$request->only('name', 'address', 'landmark'),
            'phone' => Input::phone($request->phone),
            'area_id' => $served ? $request->integer('area_id') : null,
            'area_name' => $served ? null : $request->area_name,
            'lat' => $request->filled('lat') ? $request->float('lat') : null,
            'lng' => $request->filled('lng') ? $request->float('lng') : null,
            'slot' => $served ? $request->slot : null,
            'coupon' => $served && $request->filled('coupon') ? $request->coupon : null,
            'items' => $this->items($request),
            'seen_total' => $request->integer('seen_total'),
        ]);
        // Only this phone may open the page with the address on it.
        session(['shop.placed' => $key]);
        if ($already) {
            session()->flash('already', true);
        }

        return response()->json(['go' => route('shop.placed')]);
    }

    public function placed()
    {
        $order = $this->placedOrder();

        return $order ? view('shop.placed', ['order' => $order]) : redirect()->route('shop');
    }

    public function find()
    {
        return view('shop.find');
    }

    /** Only new lookups are counted, not opening the same number again on the same phone. */
    public function look(Request $request)
    {
        $this->check($request, ['phone' => ['required', $this->phoneRule()]]);
        $phone = Input::phone($request->phone);
        $seen = session('shop.looked', []);
        if (! in_array($phone, $seen, true)) {
            $this->service->countLookup($phone, $request->ip());
            session(['shop.looked' => [...$seen, $phone]]);
        }
        session(['shop.phone' => $phone]);

        return response()->json(['go' => route('shop.orders')]);
    }

    public function orders()
    {
        $phone = session('shop.phone');
        if (! $phone) {
            return redirect()->route('shop.find');
        }
        [$past, $now] = $this->service->orders($phone)->partition(fn ($order) => in_array($order->status, ['delivered', 'partially_delivered', 'cancelled'], true));

        return view('shop.orders', ['phone' => $phone, 'groups' => array_filter(['now' => $now, 'past' => $past], fn ($g) => $g->isNotEmpty()), 'count' => $now->count() + $past->count()]);
    }

    /** One order: of the number that was looked up, or the one this phone has just placed. */
    public function order(int $number)
    {
        $phone = session('shop.phone');
        $order = $phone ? $this->service->orders($phone)->firstWhere('number', $number) : null;
        $listed = $order !== null;
        if (! $order) {
            $placed = $this->placedOrder();
            $order = $placed?->number === $number ? $placed : null;
        }

        return $order ? view('shop.order', ['order' => $order, 'listed' => $listed]) : redirect()->route('shop.find');
    }

    private function placedOrder(): ?object
    {
        $key = session('shop.placed');

        return $key ? $this->service->placed($key) : null;
    }

    private function products()
    {
        return Catalogue::where('active', true)->orderBy('category_id')->orderBy('id')->get();
    }

    /** What the bag needs to show amounts. The server works them out again. "shops" are the partners, without a name. */
    private function config($products): array
    {
        $areas = $this->service->areas();
        $prices = $this->service->prices();
        $low = $prices->groupBy('catalogue_id')->map(fn ($all) => ['from' => $all->min('price'), 'varies' => $all->min('price') !== $all->max('price')]);

        $shops = $areas->unique('partner_id')->mapWithKeys(function ($area) use ($prices) {
            $slots = $this->service->slotsOf($area->partner_id);
            $first = $slots->first();
            $until = $first ? $this->slots->openForCustomersUntil($first['slot'], $first['date']) : null;

            return [$area->partner_id => [
                'phone' => $area->phone, 'phoneLabel' => phone_label($area->phone), 'freeMin' => $area->free_delivery_min,
                'prices' => (object) $prices->where('partner_id', $area->partner_id)->pluck('price', 'catalogue_id')->all(),
                'slots' => $slots->map(fn ($slot) => ['key' => $slot['key'], 'label' => $slot['label']])->all(),
                'arrives' => $first ? t('shop.arrives', ['slot' => $first['label'], 'time' => ($until->isToday() ? '' : day_label($until).' ').clock($until)]) : null,
            ]];
        });
        $index = $shops->keys()->flip(); // the page gets a place in a list, never a partner's id

        return ['areas' => $areas, 'config' => [
            'products' => $products->map(fn (Catalogue $p) => ['id' => $p->id, 'name' => $p->name, 'unit' => $p->unit, 'photo' => $p->photoUrl(), ...($low[$p->id] ?? ['from' => null, 'varies' => false])]),
            'areas' => $areas->map(fn ($a) => ['id' => $a->id, 'cost' => $a->delivery_cost, 'shop' => $index[$a->partner_id]])->values(),
            'shops' => $shops->values(),
            'coupon' => route('shop.coupon'),
            'bag' => route('shop.bag'),
        ]];
    }

    private function itemRules(): array
    {
        return ['items' => ['required', 'array', 'max:200'], 'items.*' => ['integer', 'min:0', 'max:9999']];
    }

    /** @return array<int, int>  catalogue id => quantity */
    private function items(Request $request): array
    {
        return array_map(intval(...), $request->input('items'));
    }
}
