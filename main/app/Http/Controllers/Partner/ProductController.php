<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Models\CollectionPoint;
use App\Models\PriceHistory;
use App\Models\Product;
use App\Services\ProductService;
use App\Support\Input;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index()
    {
        return view('partner.products', $this->data());
    }

    public function prices()
    {
        return view('partner.prices', $this->data());
    }

    /** The prices of one product: selling, and cost at each supplier that carries it. */
    public function save(Request $request, ProductService $products, int $id)
    {
        $carried = array_keys(array_filter((array) $request->input('carries', [])));
        $this->check($request, [
            'selling_price' => ['required', $this->takaRule()],
            ...array_fill_keys(array_map(fn ($point) => "cost.$point", $carried), ['required', $this->takaRule()]),
        ]);
        $products->save($id, (string) $request->input('_key'), Input::taka($request->selling_price),
            collect($carried)->mapWithKeys(fn ($point) => [(int) $point => Input::taka($request->input("cost.$point"))])->all());

        return $this->done(t('products.saved'), route('products'));
    }

    public function savePrices(Request $request, ProductService $products)
    {
        $this->check($request, [
            'changes' => ['required', 'array', 'max:2000'],
            'changes.*.product' => ['required', 'integer'],
            'changes.*.point' => ['nullable', 'integer'],
            'changes.*.old' => ['nullable', 'integer'],
            'changes.*.new' => ['required', $this->takaRule()],
        ]);
        $count = $products->savePrices((string) $request->input('_key'), array_map(fn ($c) => [
            'product' => (int) $c['product'],
            'point' => isset($c['point']) ? (int) $c['point'] : null,
            'old' => isset($c['old']) ? (int) $c['old'] : null,
            'new' => Input::taka($c['new']),
        ], $request->input('changes')));

        return $this->done(t('prices.saved', ['n' => $count]), route('prices'));
    }

    public function history(int $id)
    {
        return view('partner.price-history', [
            'product' => Product::findOrFail($id),
            'changes' => PriceHistory::leftJoin('users', 'users.id', 'price_history.user_id')
                ->leftJoin('collection_points', 'collection_points.id', 'price_history.point_id')
                ->where('product_id', $id)->orderByDesc('price_history.id')->limit(100)
                ->get(['price_history.*', 'users.name as user_name', 'collection_points.name as point_name']),
        ]);
    }

    private function data(): array
    {
        return [
            'products' => Product::with('costs')->where('assigned', true)->orderBy('catalogue_id')->get(),
            'suppliers' => CollectionPoint::where('kind', 'supplier')->where('active', true)->orderBy('id')->get(),
        ];
    }
}
