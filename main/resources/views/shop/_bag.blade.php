{{-- What is in the bag, with + and −. The bag page and the sheet on the home page show the same. --}}
<div data-bag-lines class="flex flex-col"></div>
<div data-progress hidden class="flex flex-col gap-2"><b data-hint></b><div aria-hidden="true" class="h-3 overflow-hidden rounded-box bg-line"><div data-progress-bar class="h-3 bg-pond transition-[width] duration-300"></div></div>
    <p class="flex justify-between text-[14px] text-slate"><span data-taken></span><span data-free-at></span></p></div>
<x-totals live><x-total-row :label="t('shop.goods')" live="goods" /><x-total-row :label="t('shop.delivery')" live="delivery" /></x-totals>
<p data-cost-later hidden></p>
<template id="bag-line"><div class="flex gap-3 border-b border-line py-4 first:pt-0">
    <span data-photo class="flex size-24 flex-none items-center justify-center rounded-box bg-white object-cover text-slate"><x-icon name="box" size="36" width="1.5" /></span>
    <div class="flex min-w-0 flex-1 flex-col justify-between gap-2"><div><b data-put="name" class="text-[18px]"></b><div data-put="each" class="text-slate"></div><b data-no hidden class="flex gap-1.5 text-red"><x-icon name="alert" class="mt-0.5" /><span></span></b></div>
        <div class="flex flex-wrap items-center justify-between gap-2"><span class="flex h-12 w-36 flex-none items-center rounded-box bg-pond text-white"><button type="button" data-less class="flex size-12 flex-none items-center justify-center"><x-icon name="minus" size="24" width="3" /></button><b data-put="quantity" aria-live="polite" class="flex-1 text-center text-[20px]"></b><button type="button" data-add class="flex size-12 flex-none items-center justify-center"><x-icon name="plus" size="24" width="3" /></button></span><b data-put="sum" class="ml-auto text-[20px]"></b></div></div>
</div></template>
