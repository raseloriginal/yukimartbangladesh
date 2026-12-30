<x-trip-page :title="t('shop.bag')" :back="route('shop')" entry="shop">
    <div data-shop="bag" class="flex flex-1 flex-col gap-4">
        <p data-gone role="status" hidden class="flex gap-2 rounded-box border border-marigold bg-marigold-light px-4 py-3 font-semibold"><x-icon name="alert" class="mt-0.5" /><span></span></p>
        <div data-empty hidden class="m-auto flex w-full flex-col items-center gap-3 pb-20 text-center">
            <x-icon name="bag" size="112" width="1.2" class="text-pond" /><h2 class="text-[22px]">{{ t('shop.bag_empty') }}</h2><p>{{ t('shop.bag_empty_help') }}</p>
            <a href="{{ route('shop') }}" class="btn mt-2 min-h-13 w-full text-[18px]">{{ t('shop.see_products') }}</a>
        </div>
        <div data-filled hidden class="flex flex-col gap-4">
            <a href="{{ route('shop') }}" class="btn btn-2 order-last">{{ t('shop.more') }}</a>
            @include('shop._bag')
        </div>
    </div>
    <x-slot:footer><a data-go hidden href="{{ route('shop.checkout') }}" class="btn min-h-13 text-[18px]">{{ t('shop.go') }}</a></x-slot:footer>
    <x-slot:dialogs>
        @include('shop._data')
    </x-slot:dialogs>
</x-trip-page>
