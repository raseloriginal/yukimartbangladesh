<x-trip-page :title="t('shop.bag')" :back="route('shop')" entry="shop">
    <div data-shop="bag" class="flex flex-1 flex-col gap-4">
        <p data-gone role="status" hidden class="flex gap-2 rounded-box border border-marigold bg-marigold-light px-4 py-3 font-semibold"><x-icon name="alert" class="mt-0.5" /><span></span></p>
        <div data-empty hidden class="m-auto flex w-full flex-col items-center gap-3 pb-20 text-center">
            <x-icon name="bag" size="112" width="1.2" class="text-pond" /><h2 class="text-[22px]">{{ t('shop.bag_empty') }}</h2><p>{{ t('shop.bag_empty_help') }}</p>
            <a href="{{ route('shop') }}" class="btn mt-2 min-h-13 w-full text-[18px]">{{ t('shop.see_products') }}</a>
        </div>
        <div data-filled hidden class="flex flex-col gap-4">
            <div data-lines class="flex flex-col"></div>
            <a href="{{ route('shop') }}" class="btn btn-2">{{ t('shop.more') }}</a>
            <div data-progress hidden class="flex flex-col gap-2"><b data-hint></b><div aria-hidden="true" class="h-3 overflow-hidden rounded-box bg-line"><div data-progress-bar class="h-3 bg-pond"></div></div>
                <p class="flex justify-between text-[14px] text-slate"><span data-taken></span><span data-free-at></span></p></div>
            <x-totals live><x-total-row :label="t('shop.goods')" live="goods" /><x-total-row :label="t('shop.delivery')" live="delivery" /></x-totals>
            <p data-cost-later hidden></p>
        </div>
    </div>
    <x-slot:footer><a data-go hidden href="{{ route('shop.checkout') }}" class="btn min-h-13 text-[18px]">{{ t('shop.go') }}</a></x-slot:footer>
    <x-slot:dialogs>
        <template id="bag-line"><div class="flex gap-3 border-b border-line py-4 first:pt-0">
            <span data-photo class="flex size-24 flex-none items-center justify-center rounded-box bg-white object-cover text-slate"><x-icon name="box" size="36" width="1.5" /></span>
            <div class="flex min-w-0 flex-1 flex-col justify-between gap-2"><div><b data-put="name" class="text-[18px]"></b><div data-put="each" class="text-slate"></div><b data-no hidden class="flex gap-1.5 text-red"><x-icon name="alert" class="mt-0.5" /><span></span></b></div>
                <div class="flex flex-wrap items-center justify-between gap-2"><span class="flex h-12 w-36 flex-none items-center rounded-box bg-pond text-white"><button type="button" data-less class="flex size-12 flex-none items-center justify-center"><x-icon name="minus" size="24" width="3" /></button><b data-put="quantity" aria-live="polite" class="flex-1 text-center text-[20px]"></b><button type="button" data-add class="flex size-12 flex-none items-center justify-center"><x-icon name="plus" size="24" width="3" /></button></span><b data-put="sum" class="ml-auto text-[20px]"></b></div></div>
        </div></template>
        @include('shop._data')
    </x-slot:dialogs>
</x-trip-page>
