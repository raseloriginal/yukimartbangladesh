<div class="flex flex-col gap-2.5">
    <label class="flex h-13 items-center gap-2.5 rounded-box border border-slate bg-white px-3.5 focus-within:outline-3 focus-within:outline-marigold">
        <x-icon name="search" size="22" class="text-slate" />
        <input type="search" data-product-search aria-label="{{ t('add_order.search') }}" placeholder="{{ t('add_order.search') }}" autocomplete="off" class="h-12 min-w-0 flex-1 text-[18px] outline-none">
    </label>
    <div class="card">
        <div data-found class="rows"></div>
        <p data-none-found hidden class="px-4 py-3.5">{{ t('add_order.no_product') }}</p>
    </div>
    <template id="found-row">
        <button type="button" class="flex min-h-13 w-full items-center gap-3 py-1 pr-3.5 pl-2 text-left">
            <span data-photo class="flex size-10 flex-none items-center justify-center rounded-md bg-pale object-cover text-slate"><x-icon name="box" /></span>
            <span class="flex-1"><b data-put="name"></b> <span data-put="unit" class="text-[14px] text-slate"></span></span>
            <b data-put="price" class="text-[17px]"></b>
            <x-icon name="plus" size="24" width="3" class="text-pond" />
        </button>
    </template>
</div>
