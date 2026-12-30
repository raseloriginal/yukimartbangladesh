<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Catalogue;
use App\Models\Category;
use App\Models\Partner;
use App\Services\CatalogueService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Super Admin: the product list, and which partner sells what. */
class CatalogueController extends Controller
{
    public function index(CatalogueService $catalogue)
    {
        return view('admin.products', [
            'products' => Catalogue::with('category')->orderBy('category_id')->orderBy('id')->get(),
            'categories' => Category::orderBy('id')->get(),
            'partners' => Partner::orderBy('id')->pluck('name', 'id'),
            'assigned' => $catalogue->assigned()->groupBy('catalogue_id'),
        ]);
    }

    public function save(Request $request, CatalogueService $catalogue, ?int $id = null)
    {
        $this->check($request, [
            'name' => ['required', 'string', 'max:100'],
            'unit' => ['required', 'string', 'max:50'],
            'category_id' => ['required_without:new_category', 'nullable', Rule::exists('categories', 'id')],
            'new_category' => ['nullable', 'string', 'max:50'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:8192', 'dimensions:max_width=8000,max_height=8000'],
        ]);
        $catalogue->save($id, (string) $request->input('_key'), [
            'name' => trim($request->name),
            'unit' => trim($request->unit),
            'category_id' => $request->integer('category_id') ?: null,
            'new_category' => $request->filled('new_category') ? trim($request->new_category) : null,
            'active' => $id === null || $request->boolean('active'),
            'per_order' => $request->boolean('per_order'),
        ], $request->file('photo'));

        return $this->done(t('products.saved'), route('admin.products'));
    }

    /** Choose a partner, then tick the products they sell. */
    public function assignForm(CatalogueService $catalogue, ?int $id = null)
    {
        $partners = Partner::orderBy('id')->get(['id', 'name', 'active']);
        $partner = $id ? $partners->firstWhere('id', $id) ?? abort(404) : ($partners->count() === 1 ? $partners[0] : null);

        return view('admin.assign', [
            'partners' => $partners,
            'partner' => $partner,
            'groups' => Catalogue::with('category')->orderBy('category_id')->orderBy('id')->get()->groupBy('category_id'),
            'has' => $partner ? $catalogue->assigned()->where('partner_id', $partner->id)->keyBy('catalogue_id') : collect(),
        ]);
    }

    public function assign(Request $request, int $id, CatalogueService $catalogue)
    {
        $this->check($request, ['products' => ['nullable', 'array', 'max:5000'], 'products.*' => ['integer']]);
        $products = array_values(array_unique(array_map(intval(...), $request->input('products') ?? [])));
        $catalogue->assign($id, (string) $request->input('_key'), $products);

        return $this->done(t('assign.saved', ['name' => Partner::findOrFail($id)->name, 'n' => count($products)]), route('admin.assign', $id));
    }
}
