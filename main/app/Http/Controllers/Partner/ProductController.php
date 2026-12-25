<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\CollectionPoint;
use App\Models\PriceHistory;
use App\Models\Product;
use App\Services\ProductService;
use App\Support\Input;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function index()
    {
        return view('partner.products', $this->data() + ['categories' => Category::orderBy('id')->get()]);
    }

    public function prices()
    {
        return view('partner.prices', $this->data());
    }

    public function save(Request $request, ProductService $products, ?int $id = null)
    {
        $carried = array_keys(array_filter((array) $request->input('carries', [])));
        $this->check($request, [
            'name' => ['required', 'string', 'max:100'],
            'unit' => ['required', 'string', 'max:50'],
            'category_id' => ['required_without:new_category', 'nullable', Rule::exists('categories', 'id')],
            'new_category' => ['nullable', 'string', 'max:50'],
            'selling_price' => ['required', $this->takaRule()],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:8192', 'dimensions:max_width=8000,max_height=8000'],
            ...array_fill_keys(array_map(fn ($point) => "cost.$point", $carried), ['required', $this->takaRule()]),
        ]);

        $products->save($id, (string) $request->input('_key'), [
            'name' => $request->name,
            'unit' => $request->unit,
            'category_id' => $request->integer('category_id') ?: null,
            'new_category' => $request->filled('new_category') ? trim($request->new_category) : null,
            'selling_price' => Input::taka($request->selling_price),
            'active' => $id === null || $request->boolean('active'),
        ], collect($carried)->mapWithKeys(fn ($point) => [(int) $point => Input::taka($request->input("cost.$point"))])->all(), $request->file('photo'));

        return $this->done(t('products.saved'), route('products'));
    }

    public function savePrices(Request $request, ProductService $products)
    {
        $this->check($request, [
            'changes' => ['required', 'array', 'max:2000'],
            'changes.*.product' => ['required', 'integer'],
            'changes.*.point' => ['nullable', 'integer'],
            'changes.*.old' => ['required', 'integer'],
            'changes.*.new' => ['required', $this->takaRule()],
        ]);
        $count = $products->savePrices((string) $request->input('_key'), array_map(fn ($c) => [
            'product' => (int) $c['product'],
            'point' => isset($c['point']) ? (int) $c['point'] : null,
            'old' => (int) $c['old'],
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
            'products' => Product::with('costs')->orderBy('id')->get(),
            'suppliers' => CollectionPoint::where('kind', 'supplier')->where('active', true)->orderBy('id')->get(),
        ];
    }
}
