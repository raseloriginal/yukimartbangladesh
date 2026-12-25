<x-panel :title="t('products.title')" section="products" page="products" :help="t('products.help', ['n' => $products->count()])">
    <x-slot:action><button type="button" data-open="product" data-action="{{ route('products.save') }}" class="btn"><x-icon name="plus" width="3" />{{ t('products.add') }}</button></x-slot:action>
    <main class="p-4 lg:px-8 lg:py-4">
        @if ($products->isEmpty())
            <x-empty :title="t('products.empty')" :help="t('products.empty_help')" />
        @else
            <div class="card -mx-4 overflow-x-auto max-lg:rounded-none max-lg:border-x-0 lg:mx-0">
                <table class="table stack">
                    <thead><tr><th>{{ t('products.title') }}</th><th class="num">{{ t('products.selling') }}</th>@foreach ($suppliers as $supplier)<th class="num">{{ $supplier->name }}</th>@endforeach<th>{{ t('products.on_site') }}</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($products as $product)
                            @php($costs = $product->costs->pluck('cost_price', 'point_id'))
                            <tr>
                                <td><x-product-name :name="$product->name" :unit="$product->unit" :photo="$product->photoUrl()" size="size-10" /></td>
                                <td class="num font-bold" data-label="{{ t('products.selling') }}">{{ taka($product->selling_price) }}</td>
                                @foreach ($suppliers as $supplier)
                                    <td @class(['num', 'text-slate max-lg:hidden!' => ! isset($costs[$supplier->id])]) data-label="{{ $supplier->name }}">{{ isset($costs[$supplier->id]) ? taka($costs[$supplier->id]) : t('none') }}</td>
                                @endforeach
                                <td data-label="{{ t('products.on_site') }}"><x-active :on="$product->active" /></td>
                                <td class="lg:w-0 max-lg:justify-end! max-lg:pt-1!"><button type="button" data-open="product" data-mode="edit" data-action="{{ route('products.save', $product->id) }}" data-fill="{{ json_encode([
                                    'name' => $product->name, 'unit' => $product->unit, 'category_id' => $product->category_id, 'selling_price' => taka($product->selling_price), 'active' => $product->active, 'photo_url' => $product->photoUrl(),
                                    ...$costs->mapWithKeys(fn ($cost, $id) => ["cost[$id]" => taka($cost)]), ...$costs->mapWithKeys(fn ($cost, $id) => ["carries[$id]" => true]),
                                ]) }}" class="btn btn-2 btn-small">{{ t('change') }}</button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </main>
    <x-slot:dialogs>
        <x-dialog id="product" :title="t('products.add')" :edit="t('products.edit')" :action="route('products.save')" :save="t('products.save')">
            <div class="grid grid-cols-[104px_minmax(0,1fr)] gap-4 lg:grid-cols-[132px_minmax(0,1fr)]">
                <label data-preview class="flex aspect-square items-center justify-center self-start rounded-box border-2 border-dashed border-slate bg-mist bg-cover bg-center font-semibold focus-within:outline-3 focus-within:outline-marigold">
                    <span>{{ t('products.photo') }}</span><input type="file" name="photo" accept="image/jpeg,image/png,image/webp" aria-label="{{ t('products.photo') }}" class="sr-only">
                </label>
                <div class="flex flex-col gap-3">
                    <x-field name="name" :label="t('products.name')" maxlength="100" />
                    <div class="grid gap-3 lg:grid-cols-2">
                        <x-field name="unit" :label="t('products.unit')" maxlength="50" />
                        <x-field name="category_id" :label="t('products.category')">
                            @foreach ($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach
                            <option value="">+ {{ t('products.new_category') }}</option>
                        </x-field>
                    </div>
                    <div data-new-category hidden><x-field name="new_category" :label="t('products.new_category_name')" maxlength="50" /></div>
                </div>
            </div>
            <x-error for="photo" />
            <label class="flex flex-col gap-1.5">
                <span class="font-bold">{{ t('products.selling') }}</span>
                <input name="selling_price" inputmode="numeric" autocomplete="off" placeholder="৳" class="h-15 rounded-box border-2 border-ink bg-white px-4 text-right text-[28px] font-bold aria-invalid:border-red">
                <x-error for="selling_price" />
            </label>
            <section class="flex flex-col gap-2">
                <b>{{ t('products.where') }}</b>
                <div class="card rows">
                    @forelse ($suppliers as $supplier)
                        <div data-carry class="flex min-h-16 flex-wrap items-center justify-between gap-x-3 px-4 py-2">
                            <x-switch name="carries[{{ $supplier->id }}]" :label="$supplier->name" />
                            <span data-not-here class="text-slate">{{ t('products.not_here') }}</span>
                            <span data-cost hidden class="ml-auto"><input name="cost[{{ $supplier->id }}]" inputmode="numeric" autocomplete="off" placeholder="৳" aria-label="{{ t('products.cost_of', ['name' => $supplier->name]) }}" class="input input-money w-[120px]"></span>
                            <x-error for="cost[{{ $supplier->id }}]" class="w-full" />
                        </div>
                    @empty<p class="px-4 py-3">{{ t('products.no_suppliers') }}</p>@endforelse
                </div>
            </section>
            <div data-only="edit" hidden><x-switch :label="t('products.active')" /></div>
        </x-dialog>
    </x-slot:dialogs>
</x-panel>
