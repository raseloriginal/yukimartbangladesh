<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Models\CollectionPoint;
use App\Models\Lot;
use App\Models\Product;
use App\Models\User;
use App\Services\LoginService;
use App\Services\LotService;
use App\Support\Input;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Suppliers and own stores: the places products are collected from. */
class PointController extends Controller
{
    public function suppliers(?int $id = null)
    {
        $suppliers = CollectionPoint::where('kind', 'supplier')->withCount('products')->orderBy('id')->get();

        return view('partner.suppliers', [
            'suppliers' => $suppliers,
            'listOnly' => $id === null, // on a phone the list and the details are separate pages
            'chosen' => $id ? CollectionPoint::where('kind', 'supplier')->with('products', 'login')->findOrFail($id)
                : $suppliers->first()?->load('products', 'login'),
        ]);
    }

    public function addSupplier(Request $request, LoginService $logins)
    {
        $this->check($request, $this->placeRules() + ['phone' => ['required', $this->phoneRule()]]);
        $password = $logins->addSupplier((string) $request->input('_key'), $this->place($request) + ['phone' => Input::phone($request->phone)]);

        return TeamController::passwordReply(User::where('phone', Input::phone($request->phone))->firstOrFail(), $password);
    }

    public function updateSupplier(Request $request, int $id)
    {
        $this->check($request, $this->placeRules());
        DB::transaction(function () use ($request, $id) {
            $supplier = CollectionPoint::where('kind', 'supplier')->findOrFail($id);
            $supplier->update($this->place($request) + ['active' => $request->boolean('active')]);
            User::where('point_id', $id)->update(['name' => $request->name, 'active' => $request->boolean('active')]);
        });

        return $this->done(t('suppliers.saved'), route('suppliers.show', $id));
    }

    public function ownStore(?int $id = null)
    {
        $stores = CollectionPoint::where('kind', 'own_store')->orderBy('id')->get();
        $store = $id ? $stores->firstWhere('id', $id) ?? abort(404) : $stores->first();

        return view('partner.own-store', [
            'stores' => $stores,
            'store' => $store,
            'lots' => $store ? Lot::with('product')->where('point_id', $store->id)->orderByDesc('bought_on')->orderByDesc('id')->get() : collect(),
            'products' => Product::where('assigned', true)->orderBy('name')->get(),
        ]);
    }

    public function saveStore(Request $request, ?int $id = null)
    {
        $this->check($request, $this->placeRules());
        $store = $id ? CollectionPoint::where('kind', 'own_store')->findOrFail($id) : new CollectionPoint(['kind' => 'own_store']);
        $store->fill($this->place($request))->save();

        return $this->done(t('own_store.saved'), route('own-store', $store->id));
    }

    public function addLot(Request $request, int $id, LotService $lots)
    {
        $this->check($request, [
            'product_id' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:1', 'max:99999'],
            'cost_price' => ['required', $this->takaRule()],
            'bought_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);
        $lots->add((string) $request->input('_key'), $id, $request->integer('product_id'), $request->integer('quantity'),
            Input::taka($request->cost_price), $request->bought_on);

        return $this->done(t('own_store.lot_saved'), route('own-store', $id));
    }

    private function placeRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ];
    }

    private function place(Request $request): array
    {
        return ['name' => $request->name, 'lat' => (float) $request->lat, 'lng' => (float) $request->lng];
    }
}
