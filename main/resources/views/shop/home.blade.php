<x-base :title="t('app')" entry="shop">
{{-- data-view: "home", or "list" while a category or a search is open. On a phone the list has a smaller header. --}}
<div data-shop="home" data-view="home" class="group/shop flex min-h-dvh flex-col">
    {{-- On a phone the logo and area scroll away; the search stays. --}}
    <header class="sticky top-0 z-30 bg-pond text-white max-lg:group-data-[view=home]/shop:top-[-88px] lg:static">
        <div class="mx-auto flex w-full max-w-[1312px] flex-wrap items-center gap-x-2 gap-y-3 px-4 py-3 max-lg:group-data-[view=list]/shop:pl-1 lg:gap-x-8 lg:px-6 lg:py-4">
            <a href="{{ route('shop') }}" data-home aria-label="{{ t('shop.back_home') }}" class="hidden size-12 flex-none items-center justify-center max-lg:group-data-[view=list]/shop:flex"><x-icon name="back" size="26" width="2.5" /></a>
            <div class="min-w-0 flex-1 basis-[calc(100%-60px)] max-lg:group-data-[view=list]/shop:hidden lg:flex-none lg:basis-auto">
                <div class="flex h-7 items-center gap-3 lg:h-8"><h1><x-logo light class="h-7 lg:h-8" /></h1>
                    <button type="button" data-install hidden class="ml-auto flex h-8 flex-none items-center rounded-box bg-marigold px-3 text-[14px] font-bold text-ink lg:ml-0">{{ t('install_button') }}</button></div>
                <button type="button" data-open="ask-area" class="mt-1 flex min-h-11 w-full max-w-[340px] items-center gap-2 rounded-box border border-white/40 px-3 text-left text-[15px]">
                    <x-icon name="locate" size="18" class="flex-none" /><span class="flex-none">{{ t('shop.your_area') }}</span>
                    <b data-area-name data-unpicked="{{ t('shop.pick_area') }}" class="min-w-0 flex-1 truncate text-[16px]">{{ t('shop.pick_area') }}</b><x-icon name="next" size="18" width="3" class="flex-none rotate-90" />
                </button>
            </div>
            <a data-call hidden href="tel:" aria-label="{{ t('shop.call_label') }}" class="flex size-12 flex-none items-center justify-center gap-2.5 rounded-box border border-white/40 max-lg:group-data-[view=list]/shop:hidden lg:order-1 lg:w-auto lg:border-0">
                <x-icon name="phone" size="24" /><span class="hidden leading-snug lg:block">{{ t('shop.call_too') }}<b data-phone class="block text-[17px]"></b></span>
            </a>
            <label class="flex h-12 min-w-0 flex-1 basis-[150px] items-center gap-2.5 rounded-box bg-white px-3.5 text-ink focus-within:outline-3 focus-within:outline-offset-2 focus-within:outline-marigold lg:basis-[280px]">
                <x-icon name="search" size="22" class="text-slate" /><input type="search" data-search aria-label="{{ t('shop.search') }}" placeholder="{{ t('shop.search_hint') }}" autocomplete="off" enterkeyhint="search" class="h-full w-full min-w-0 outline-none">
            </label>
            <a href="{{ route('shop.find') }}" class="flex h-12 flex-none items-center gap-2 rounded-box border-2 border-white px-3 font-bold max-lg:group-data-[view=list]/shop:hidden lg:order-1 lg:border lg:border-white/40 lg:px-4"><x-icon name="list" class="max-lg:hidden" />{{ t('shop.check') }}</a>
        </div>
    </header>
    <div class="border-b border-line bg-white max-lg:group-data-[view=list]/shop:hidden">
        <p class="mx-auto flex max-w-[1312px] items-center gap-2 px-4 py-2.5 text-[15px] lg:px-6"><x-icon name="clock" class="text-pond" />
<span data-when></span></p>
    </div>
    <main class="mx-auto flex w-full max-w-[1312px] flex-1 items-start gap-8 lg:px-6 lg:pt-5 lg:pb-10">
        <div class="flex min-w-0 flex-1 flex-col lg:gap-5">
            <p data-gone role="status" hidden class="mx-4 mt-3 flex gap-2 rounded-box border border-marigold bg-marigold-light px-4 py-3 font-semibold lg:mx-0 lg:mt-0"><x-icon name="alert" class="mt-0.5" /><span></span></p>
            @if ($products->isEmpty())
                <div class="p-4 lg:p-0"><x-empty :title="t('shop.no_products')" :help="t('shop.no_products_help')"><a data-call hidden href="tel:" class="btn btn-2"><x-icon name="phone" size="24" /><span>{{ t('call') }}: <span data-phone></span></span></a></x-empty></div>
            @else
                <nav aria-label="{{ t('shop.categories') }}" class="noscroll sticky top-[72px] z-20 flex gap-2 overflow-x-auto bg-mist px-4 py-2 lg:static lg:flex-wrap lg:gap-2.5 lg:overflow-visible lg:p-0">
                    @foreach ($categories as $category)
                        <button type="button" data-category="{{ $category->id }}" aria-pressed="false" class="flex h-12 flex-none items-center gap-1.5 rounded-box border-2 border-line bg-white pr-3.5 pl-1.5 aria-pressed:border-pond aria-pressed:bg-pond-light aria-pressed:text-pond lg:h-14 lg:pr-4 lg:pl-2">
                            <x-photo :product="$category->picture" size="size-9" /><span class="text-[15px] leading-snug font-semibold whitespace-nowrap">{{ $category->name }}</span>
                        </button>
                    @endforeach
                </nav>
                <h2 data-title hidden class="px-4 pt-3 text-[20px] lg:p-0"></h2>
                <div data-none hidden class="flex flex-col gap-4 px-4 pt-3 pb-8 lg:max-w-md lg:p-0"><p>{{ t('shop.none_help') }}</p><a data-call hidden href="tel:" class="btn btn-2"><x-icon name="phone" size="24" /><span>{{ t('call') }}: <span data-phone></span></span></a></div>
                <div data-grid class="grid grid-cols-2 gap-x-3.5 gap-y-5 px-4 pt-3.5 pb-6 lg:grid-cols-[repeat(auto-fill,minmax(156px,1fr))] lg:gap-x-4 lg:gap-y-6 lg:p-0">
                    @foreach ($products as $product)
                        <article data-product="{{ $product->id }}" data-of="{{ $product->category_id }}" class="flex flex-col gap-1.5">
                            <div class="flex h-32 items-center justify-center overflow-hidden rounded-box bg-white lg:h-35">@if ($product->photoUrl())<img src="{{ $product->photoUrl() }}" alt="" loading="lazy" class="size-30 object-cover lg:size-32">@else<x-icon name="box" size="44" width="1.5" class="text-slate" />@endif</div>
                            <div class="flex-1"><h3 data-name class="font-semibold">{{ $product->name }}</h3>
                                <p class="flex items-baseline justify-between gap-2"><span class="text-[14px] text-slate">{{ $product->unit }}</span><b data-price class="text-right text-[20px]"></b></p></div>
                            <p data-no hidden class="flex min-h-12 items-center justify-center rounded-box border border-line px-2 text-center text-[14px] leading-snug text-slate"></p>
                            <button type="button" data-add aria-label="{{ t('shop.add', ['name' => $product->name]) }}" class="flex h-12 items-center justify-center rounded-box border-2 border-pond bg-white text-pond"><x-icon name="plus" size="24" width="3" /></button>
                            <div data-some hidden class="flex h-12 items-center rounded-box bg-pond text-white">
                                <button type="button" data-less aria-label="{{ t('shop.less', ['name' => $product->name]) }}" class="flex size-12 items-center justify-center"><x-icon name="minus" size="24" width="3" /></button>
                                <b data-quantity aria-live="polite" class="flex-1 text-center text-[20px]"></b>
                                <button type="button" data-add aria-label="{{ t('shop.add', ['name' => $product->name]) }}" class="flex size-12 items-center justify-center"><x-icon name="plus" size="24" width="3" /></button>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </div>
        <aside class="card sticky top-5 hidden max-h-[calc(100dvh-40px)] w-[320px] flex-none overflow-y-auto lg:block">
            <h2 class="px-4 pt-3.5 pb-2.5">{{ t('shop.bag') }}</h2>
            <p data-empty class="px-4 pb-5 text-slate">{{ t('shop.bag_empty') }}। {{ t('shop.bag_empty_help') }}</p>
            <div data-filled hidden>
                <div data-lines class="rows border-t border-line"></div>
                <div class="flex border-t border-line"><span class="flex-1 px-4 py-2.5">{{ t('shop.delivery') }}</span><span data-total="delivery" class="w-[116px] flex-none border-l border-line px-4 py-2.5 text-right font-semibold"></span></div>
                <div class="flex items-center justify-between border-t-4 border-double border-ink px-4 py-2"><b class="text-[18px]">{{ t('shop.total') }}</b><b data-total="total" class="text-[32px]"></b></div>
                <div class="flex flex-col gap-3 px-4 pt-1 pb-4">
                    <p data-cost-later hidden></p>
                    <p data-hint class="rounded-box bg-mist px-3 py-2.5"></p>
                    <a href="{{ route('shop.checkout') }}" class="btn">{{ t('shop.go') }}</a>
                    <p class="text-slate">{{ t('shop.cash_short') }}।</p>
                </div>
            </div>
        </aside>
    </main>
    <footer class="border-t border-line lg:bg-white"><div class="mx-auto flex max-w-[1312px] items-center justify-between gap-4 px-4 pt-5 pb-7 text-[14px] text-slate lg:px-6 lg:py-4 lg:text-[15px]">
        <x-logo class="h-6 flex-none" /><span class="lg:hidden">{{ t('shop.cash_short') }}</span>@if ($areas->isNotEmpty())<span class="max-lg:hidden">{{ t('shop.serves', ['areas' => $areas->pluck('name')->join(', ', t('shop.and'))]) }}</span>@endif
    </div></footer>
    <a data-bar hidden href="{{ route('shop.bag') }}" class="sticky bottom-0 z-30 block border-t border-line bg-white px-4 pt-3 pb-4 lg:hidden">
        <span class="flex min-h-15 items-center gap-3 rounded-box bg-pond px-4 py-1.5 text-white">
            <span class="min-w-0 flex-1"><b data-bag-count class="block text-[18px]"></b><span data-hint class="block text-[14px]"></span></span>
            <b data-total="goods" class="text-[24px]"></b><x-icon name="next" size="22" width="2.5" />
        </span>
    </a>
</div>
<template id="aside-line"><div class="flex"><div class="min-w-0 flex-1 px-4 py-2.5"><b class="font-semibold" data-put="name"></b><div class="text-slate" data-put="detail"></div></div><span class="w-[116px] flex-none border-l border-line px-4 py-2.5 text-right font-semibold" data-put="sum"></span></div></template>
{{-- On a phone the bag opens over the products, so nothing else loads and the place in the list stays. --}}
<x-dialog id="bag-sheet" :title="t('shop.bag')">
    <div data-filled hidden class="flex flex-col gap-4">
        @include('shop._bag')
        <a data-go hidden href="{{ route('shop.checkout') }}" class="btn sticky bottom-0 min-h-13 flex-none text-[18px]">{{ t('shop.go') }}</a>
    </div>
</x-dialog>
<x-dialog id="ask-area" :title="t('shop.ask_title')">
    <div class="flex flex-col gap-4">
        <p>{{ t('shop.ask_help') }}</p>
        <button type="button" data-locate autofocus class="btn min-h-13 text-[18px]"><x-icon name="locate" size="22" /><span>{{ t('shop.ask_locate') }}</span></button>
        <p data-locate-problem role="alert" hidden class="flex gap-2 rounded-box border border-marigold bg-marigold-light px-4 py-3 font-semibold"><x-icon name="alert" class="mt-0.5" /><span></span></p>
        <p class="text-[14px] text-slate">{{ t('shop.ask_private') }}</p>
        <div class="flex flex-col gap-2"><h2 class="text-[18px]">{{ t('shop.ask_or') }}</h2>
            @if ($areas->count() > 8)<input type="search" data-area-search aria-label="{{ t('shop.area_search') }}" placeholder="{{ t('shop.area_search') }}" autocomplete="off" class="input">@endif
            <div class="grid grid-cols-2 gap-2">
                @foreach ($areas as $area)<button type="button" data-pick-area="{{ $area->id }}" aria-pressed="false" class="group btn btn-2 whitespace-normal aria-pressed:bg-pond aria-pressed:text-white"><x-icon name="check" size="18" width="3" class="hidden group-aria-pressed:block" />{{ $area->name }}</button>@endforeach
                <button type="button" data-pick-area="0" aria-pressed="false" class="group btn btn-2 col-span-2 border-dashed aria-pressed:bg-pond aria-pressed:text-white"><x-icon name="check" size="18" width="3" class="hidden group-aria-pressed:block" />{{ t('shop.other_area') }}</button>
            </div>
        </div>
    </div>
</x-dialog>
<script type="application/json" id="shop-boundaries">@json((object) $boundaries->all())</script>
@include('shop._data')
</x-base>
