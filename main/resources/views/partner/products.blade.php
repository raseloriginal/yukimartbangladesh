<x-panel :title="t('products.title')" section="products" page="products" :help="t('products.help', ['n' => $products->count()])">
    <main class="flex flex-col gap-4 p-4 lg:px-8 lg:py-4">
        @php($missing = $products->whereNull('selling_price')->count())
        @if ($missing)<x-notice :title="t('products.missing', ['n' => $missing])"><p>{{ t('products.missing_help') }}</p></x-notice>@endif
        @if ($products->isEmpty())
            <x-empty :title="t('products.empty')" :help="t('products.empty_help')" />
        @else
            <div class="card -mx-4 overflow-x-auto max-lg:rounded-none max-lg:border-x-0 lg:mx-0">
                <table class="table stack">
                    <thead><tr><th>{{ t('products.title') }}</th><th class="num">{{ t('products.selling') }}</th>@foreach ($suppliers as $supplier)<th class="num">{{ $supplier->name }}</th>@endforeach<th>{{ t('products.on_site') }}</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($products as $product)
                            @php($costs = $product->costs->pluck('cost_price', 'point_id'))
                            <tr @class(['bg-marigold-light' => $product->selling_price === null])>
                                <td><x-product-name :name="$product->name" :unit="$product->unit" :photo="$product->photoUrl()" size="size-10" /></td>
                                <td class="num font-bold" data-label="{{ t('products.selling') }}">{{ $product->selling_price === null ? t('products.no_price') : taka($product->selling_price) }}</td>
                                @foreach ($suppliers as $supplier)
                                    <td @class(['num', 'text-slate max-lg:hidden!' => ! isset($costs[$supplier->id])]) data-label="{{ $supplier->name }}">{{ isset($costs[$supplier->id]) ? taka($costs[$supplier->id]) : t('none') }}</td>
                                @endforeach
                                <td data-label="{{ t('products.on_site') }}"><x-active :on="$product->active" /></td>
                                <td class="lg:w-0 max-lg:justify-end! max-lg:pt-1!"><button type="button" data-open="product" data-action="{{ route('products.save', $product->id) }}" data-fill="{{ json_encode([
                                    'product' => $product->name.' '.$product->unit, 'selling_price' => $product->selling_price === null ? '' : taka($product->selling_price),
                                    ...$costs->mapWithKeys(fn ($cost, $id) => ["cost[$id]" => taka($cost)]), ...$costs->mapWithKeys(fn ($cost, $id) => ["carries[$id]" => true]),
                                ]) }}" @class(['btn btn-small whitespace-nowrap', 'btn-2' => $product->selling_price !== null])>{{ t($product->selling_price === null ? 'products.set_price' : 'products.edit_price') }}</button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </main>
    <x-slot:dialogs>
        <x-dialog id="product" :title="t('products.edit_price')" action="/" :save="t('products.save_price')">
            <b data-text="product" class="text-[20px]"></b>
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
        </x-dialog>
    </x-slot:dialogs>
</x-panel>
