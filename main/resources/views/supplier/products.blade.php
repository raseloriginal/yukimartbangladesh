<x-supplier-page :title="t('supplier.nav.products')" :help="t('supplier.products_help', ['n' => $products->count()])" page="products">
    @if ($products->isEmpty())
        <x-empty :title="t('supplier.no_products')" :help="t('supplier.no_products_help')" />
    @else
        <div class="rows -mx-4 -mt-5 border-b border-line bg-white">
            @foreach ($products as $product)
                <div class="flex min-h-14 items-center gap-3 px-4 py-1.5">
                    <x-photo :src="App\Models\Product::photoLink($product->photo)" size="size-11" />
                    <div class="min-w-0 flex-1"><b class="text-[17px]">{{ $product->name }}</b> <span class="text-slate">{{ $product->unit }}</span></div>
                    <b class="text-[19px]">{{ taka($product->cost) }}</b>
                </div>
            @endforeach
        </div>
        <p>{{ t('supplier.price_changed') }}</p>
    @endif
</x-supplier-page>
