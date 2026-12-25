<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Partner\CustomerController;
use App\Models\Area;
use App\Models\Category;
use App\Models\Product;
use App\Services\ShopService;
use App\Services\Slots;
use App\Support\Input;
use Illuminate\Http\Request;

/** The customer website of one shop. There are no accounts: every order is placed as a guest. */
class ShopController extends Controller
{
    public function home(Slots $slots)
    {
        $products = $this->products();
        $first = $slots->forCustomers()->first();

        return view('shop.home', [
            'products' => $products,
            'categories' => Category::whereIn('id', $products->pluck('category_id'))->orderBy('id')->get()
                ->each(fn ($c) => $c->picture = $products->where('category_id', $c->id)->first(fn ($p) => $p->photo) ?? $products->firstWhere('category_id', $c->id)),
            'slot' => $first,
            'until' => $first ? $slots->openForCustomersUntil($first['slot'], $first['date']) : null,
            ...$this->config($products),
        ]);
    }

    public function bag()
    {
        return view('shop.bag', $this->config($this->products()));
    }

    public function checkout(Slots $slots)
    {
        return view('shop.checkout', ['slots' => $slots->forCustomers(), ...$this->config($this->products())]);
    }

    /** "লাগান": shows the discount before the order is placed. It is checked again with the order. */
    public function coupon(Request $request, ShopService $service)
    {
        $this->check($request, ['coupon' => ['required', 'string', 'max:30'], ...$this->itemRules()]);

        return response()->json(['coupon' => $service->coupon($request->coupon, $service->lines($this->items($request)))]);
    }

    public function place(Request $request, ShopService $service)
    {
        $this->check($request, [
            ...CustomerController::rules(),
            'phone' => ['required', $this->phoneRule()],
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
            'slot' => ['required', 'string'],
            'coupon' => ['nullable', 'string', 'max:30'],
            'seen_total' => ['required', 'integer'],
            ...$this->itemRules(),
        ]);
        $key = (string) $request->input('_key');
        $already = $service->place($key, [
            ...$request->only('name', 'address', 'landmark'),
            'phone' => Input::phone($request->phone),
            'area_id' => $request->integer('area_id'),
            'lat' => $request->filled('lat') ? $request->float('lat') : null,
            'lng' => $request->filled('lng') ? $request->float('lng') : null,
            'slot' => $request->slot,
            'coupon' => $request->filled('coupon') ? $request->coupon : null,
            'items' => $this->items($request),
            'seen_total' => $request->integer('seen_total'),
        ]);
        // Only this phone may open the page with the address on it.
        session([$this->mine('placed') => $key]);
        if ($already) {
            session()->flash('already', true);
        }

        return response()->json(['go' => route('shop.placed')]);
    }

    public function placed(ShopService $service)
    {
        $order = $this->placedOrder($service);

        return $order ? view('shop.placed', ['order' => $order]) : redirect()->route('shop');
    }

    public function find()
    {
        return view('shop.find');
    }

    /** Only new lookups are counted, not opening the same number again on the same phone. */
    public function look(Request $request, ShopService $service)
    {
        $this->check($request, ['phone' => ['required', $this->phoneRule()]]);
        $phone = Input::phone($request->phone);
        $seen = session($this->mine('looked'), []);
        if (! in_array($phone, $seen, true)) {
            $service->countLookup($phone, $request->ip());
            session([$this->mine('looked') => [...$seen, $phone]]);
        }
        session([$this->mine('phone') => $phone]);

        return response()->json(['go' => route('shop.orders')]);
    }

    public function orders(ShopService $service)
    {
        $phone = session($this->mine('phone'));
        if (! $phone) {
            return redirect()->route('shop.find');
        }
        [$past, $now] = $service->orders($phone)->partition(fn ($order) => in_array($order->status, ['delivered', 'partially_delivered', 'cancelled'], true));

        return view('shop.orders', ['phone' => $phone, 'groups' => array_filter(['now' => $now, 'past' => $past], fn ($g) => $g->isNotEmpty()), 'count' => $now->count() + $past->count()]);
    }

    /** One order: of the number that was looked up, or the one this phone has just placed. */
    public function order(int $number, ShopService $service)
    {
        $phone = session($this->mine('phone'));
        $order = $phone ? $service->orders($phone)->firstWhere('number', $number) : null;
        $listed = $order !== null;
        if (! $order) {
            $placed = $this->placedOrder($service);
            $order = $placed?->number === $number ? $placed : null;
        }

        return $order ? view('shop.order', ['order' => $order, 'listed' => $listed]) : redirect()->route('shop.find');
    }

    private function placedOrder(ShopService $service): ?object
    {
        $key = session($this->mine('placed'));

        return $key ? $service->placed($key) : null;
    }

    /** One browser may use several shops. */
    private function mine(string $what): string
    {
        return 'shop.'.app('shop')->id.'.'.$what;
    }

    private function products()
    {
        return Product::orderBy('category_id')->orderBy('id')->get();
    }

    /** What the bag needs to show amounts. The server works them out again. */
    private function config($products): array
    {
        $areas = Area::orderBy('id')->get(['id', 'name', 'delivery_cost']);

        return ['areas' => $areas, 'config' => [
            'slug' => app('shop')->slug,
            'products' => $products->map(fn (Product $p) => ['id' => $p->id, 'name' => $p->name, 'unit' => $p->unit, 'price' => $p->selling_price, 'photo' => $p->photoUrl()]),
            'areas' => $areas->map(fn (Area $a) => ['id' => $a->id, 'cost' => $a->delivery_cost]),
            'freeMin' => app('shop')->free_delivery_min,
            'coupon' => route('shop.coupon'),
            'bag' => route('shop.bag'),
        ]];
    }

    private function itemRules(): array
    {
        return ['items' => ['required', 'array', 'max:200'], 'items.*' => ['integer', 'min:0', 'max:9999']];
    }

    /** @return array<int, int> */
    private function items(Request $request): array
    {
        return array_map(intval(...), $request->input('items'));
    }
}
