<x-panel :title="t('prices.title')" section="products" page="prices" :help="t('prices.help')">
    <form id="prices" data-ajax data-prices method="post" action="{{ route('prices.save') }}" class="flex flex-col gap-4 p-4 lg:px-8 lg:py-4" novalidate>
        <div class="grid gap-3 lg:grid-cols-[1fr_240px]">
            <label class="flex flex-col gap-1"><span class="label">{{ t('prices.search') }}</span><input type="search" data-search autocomplete="off" class="input"></label>
            <label class="flex flex-col gap-1"><span class="label">{{ t('prices.supplier') }}</span><select data-supplier class="input"><option value="">{{ t('prices.all') }}</option>@foreach ($suppliers as $supplier)<option value="{{ $supplier->id }}">{{ $supplier->name }}</option>@endforeach</select></label>
        </div>
        <x-error />
        @if ($products->isEmpty())<x-empty :title="t('products.empty')" :help="t('products.empty_help')" />@else
        <div class="card -mx-4 overflow-x-auto max-lg:rounded-none max-lg:border-x-0 lg:mx-0">
            <table class="table stack">
                <thead><tr><th>{{ t('products.title') }}</th><th class="num">{{ t('products.selling') }}</th>@foreach ($suppliers as $supplier)<th class="num" data-column="{{ $supplier->id }}">{{ t('prices.cost_head', ['name' => $supplier->name]) }}</th>@endforeach<th></th></tr></thead>
                <tbody>
                    @foreach ($products as $product)
                        @php($costs = $product->costs->pluck('cost_price', 'point_id'))
                        <tr data-product="{{ $product->name }}">
                            <td><span class="flex w-full items-center justify-between gap-2"><x-product-name :name="$product->name" :unit="$product->unit" :photo="$product->photoUrl()" />
                                <button type="button" data-history="{{ route('prices.history', $product->id) }}" aria-label="{{ t('prices.history_of', ['name' => $product->name]) }}" title="{{ t('prices.history') }}" class="flex size-11 flex-none items-center justify-center text-pond"><x-icon name="clock" size="22" /></button></span></td>
                            <td class="num py-1.5! max-lg:py-1!" data-label="{{ t('products.selling') }}"><input data-old="{{ $product->selling_price }}" data-id="{{ $product->id }}" value="{{ $product->selling_price === null ? '' : taka($product->selling_price) }}" @if ($product->selling_price === null) placeholder="{{ t('products.no_price') }}" @endif inputmode="numeric" autocomplete="off" aria-label="{{ $product->name }}, {{ t('products.selling') }}" class="input input-money h-10! w-[110px]"></td>
                            @foreach ($suppliers as $supplier)
                                @if (isset($costs[$supplier->id]))
                                    <td class="num py-1.5! max-lg:py-1!" data-column="{{ $supplier->id }}" data-label="{{ t('prices.cost_head', ['name' => $supplier->name]) }}"><input data-old="{{ $costs[$supplier->id] }}" data-id="{{ $product->id }}" data-point="{{ $supplier->id }}" value="{{ taka($costs[$supplier->id]) }}" inputmode="numeric" autocomplete="off" aria-label="{{ $product->name }}, {{ t('products.cost_of', ['name' => $supplier->name]) }}" class="input input-money h-10! w-[110px]"></td>
                                @else
                                    <td class="num text-slate max-lg:hidden!" data-column="{{ $supplier->id }}">{{ t('none') }}</td>
                                @endif
                            @endforeach
                            <td class="text-[14px] font-semibold max-lg:flex-col max-lg:items-start! max-lg:gap-0! lg:min-w-[170px]"><span data-below hidden class="flex items-center gap-1.5 text-red"><x-icon name="alert" />{{ t('prices.below') }}</span><span data-changed hidden class="block">{{ t('prices.changed') }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </form>
    <x-slot:footer><x-footer><span class="hidden flex-1 lg:block">{{ t('prices.footer') }}</span><button form="prices" data-save data-nothing="{{ t('prices.nothing') }}" disabled class="btn max-lg:w-full">{{ t('prices.nothing') }}</button></x-footer></x-slot:footer>
    <x-slot:dialogs><x-dialog id="history" :title="t('prices.history')" ><div data-body></div></x-dialog></x-slot:dialogs>
</x-panel>
