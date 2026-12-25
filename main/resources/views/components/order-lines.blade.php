{{-- Rows are drawn by order.js. --}}
<div data-lines-box hidden class="card"><div data-lines class="rows"></div></div>
<p data-no-lines class="card px-4 py-3.5">{{ t('add_order.no_items') }}</p>
<x-error for="items" />
<template id="line-row">
    <div class="flex items-center gap-3 px-4 py-2">
        <span data-photo class="hidden size-12 lg:flex flex-none items-center justify-center rounded-md bg-pale object-cover text-slate"><x-icon name="box" /></span>
        <span class="min-w-0 flex-1"><b data-put="name"></b><span class="block text-[14px] text-slate"><span data-put="unit"></span>, <span data-put="price"></span></span></span>
        <span class="flex h-12 w-36 flex-none items-center rounded-box bg-pond text-white">
            <button type="button" data-step="-1" aria-label="{{ t('fewer') }}" class="flex size-12 flex-none items-center justify-center"><x-icon name="minus" size="24" width="3" /></button>
            <input inputmode="numeric" class="h-full w-full min-w-0 flex-1 text-center text-[20px] font-bold">
            <button type="button" data-step="1" aria-label="{{ t('more') }}" class="flex size-12 flex-none items-center justify-center"><x-icon name="plus" size="24" width="3" /></button>
        </span>
        <b data-sum class="w-16 flex-none text-right text-[17px] lg:w-20"></b>
    </div>
</template>
