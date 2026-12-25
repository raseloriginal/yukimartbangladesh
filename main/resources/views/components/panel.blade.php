{{-- The partner, staff and admin frame: sidebar on a computer, bottom menu on a phone. --}}
@props(['title', 'section', 'page' => null, 'help' => null, 'back' => null, 'live' => false])
@php
    $user = auth()->user();
    $menu = match ($user->role) {
        'partner' => [
        'orders' => ['list', 'orders', ['orders' => 'all_orders', 'orders.create' => 'new_order', 'customers' => 'customers']],
        'delivery' => ['truck', 'dispatch', ['dispatch' => 'dispatch', 'trips' => 'trips']],
        'products' => ['tag', 'products', ['products' => 'product', 'prices' => 'prices', 'suppliers' => 'suppliers', 'own-store' => 'own_store']],
        'money' => ['cash', 'dues', ['dues' => 'dues', 'payables' => 'payables']],
        'settings' => ['gear', 'team', ['team' => 'team', 'settings' => 'slots']],
    ],
        'staff' => [
        'orders' => ['list', 'orders', []],
        'customers' => ['user', 'customers', []],
        'dispatch' => ['truck', 'dispatch', []],
    ],
        'admin' => [
            'partners' => ['user', 'admin.partners', []],
            'catalogue' => ['tag', 'admin.products', ['admin.products' => 'product', 'admin.assign' => 'assign']],
            'areas' => ['arrow', 'admin.areas', []],
            'requests' => ['list', 'admin.requests', []],
        ],
    };
    if ($user->role === 'staff') {
        $section = ['customers' => 'customers', 'delivery' => 'dispatch'][$page ?? $section] ?? $section;
    }
    // Settlements waiting for the partner, shown beside the Trips page.
    $toCheck = $user->isPartner() ? App\Models\Trip::where('stage', 'submitted')->count() : 0;
    // Orders from places nobody serves yet, waiting for the admin.
    $waiting = $user->role === 'admin' ? App\Models\OrderRequest::where('status', 'waiting')->count() : 0;
    $sub = $menu[$section][2] ?? [];
@endphp
<x-base :$title :$live>
<div class="lg:flex">
    <aside class="side-menu sticky top-0 hidden h-dvh w-[232px] flex-none flex-col overflow-y-auto border-r border-line bg-white px-3 py-5 lg:flex">
        <div class="px-3 pb-4">
            <x-logo class="my-0.5 h-8 self-start" />
            <div class="text-slate">{{ $user->partner?->name ?? t('admin.role') }}</div>
        </div>
        <nav aria-label="{{ t('nav.main') }}" class="flex flex-col gap-1">
            @foreach ($menu as $key => [$icon, $route, $pages])
                <a href="{{ route($route) }}" @if ($key === $section && ! $pages) aria-current="page" @endif
                   @class(['flex min-h-12 items-center gap-3 rounded-box px-3', 'bg-pond font-bold text-white' => $key === $section, 'font-medium' => $key !== $section])>
                    <x-icon :name="$icon" size="22" />{{ t('nav.'.$key) }}@if ($key === 'delivery' && $key !== $section)<x-count :n="$toCheck" />@elseif ($key === 'requests')<x-count :n="$waiting" text="requests.waiting_n" />@endif
                </a>
                @if ($key === $section && $pages)
                    <div class="flex flex-col pb-1 pl-[46px]">
                        @foreach ($pages as $name => $label)
                            <a href="{{ route($name) }}" @if ($name === $page) aria-current="page" @endif @class(['flex min-h-10 items-center', 'font-bold text-pond' => $name === $page])>{{ t('nav.'.$label) }}@if ($name === 'trips')<x-count :n="$toCheck" />@endif</a>
                        @endforeach
                    </div>
                @endif
            @endforeach
        </nav>
        <form method="post" action="{{ route('logout') }}" class="mt-auto px-3 pt-4">
            @csrf
            <div class="text-slate">{{ $user->name }}</div>
            <button class="min-h-10 font-semibold text-pond">{{ t('logout') }}</button>
        </form>
    </aside>

    <div class="flex min-h-dvh min-w-0 flex-1 flex-col pb-16 lg:pb-0">
        <header class="flex flex-wrap items-center justify-between gap-3 bg-white px-4 py-2.5 lg:bg-transparent lg:px-8 lg:pt-5 lg:pb-0">
            <div class="flex min-w-0 flex-1 basis-32 items-center gap-2">
                @if ($back)
                    <a href="{{ $back }}" aria-label="{{ t('pages.prev') }}" class="-ml-2 flex size-11 flex-none items-center justify-center lg:hidden"><x-icon name="back" size="26" /></a>
                @endif
                <div class="min-w-0">
                    <h1>{{ $title }}</h1>
                    @if ($help)<p class="text-slate">{{ $help }}</p>@endif
                </div>
            </div>
            @isset($action)<div class="flex flex-wrap items-center gap-3">{{ $action }}</div>@endisset
        </header>
        @if ($sub && ! $back)
            <nav aria-label="{{ t('nav.section') }}" class="noscroll flex gap-2 overflow-x-auto border-b border-line bg-white px-4 pb-2.5 lg:hidden">
                @foreach ($sub as $name => $label)
                    <a href="{{ route($name) }}" @if ($name === $page) aria-current="page" @endif
                       @class(['flex min-h-10 flex-none items-center rounded-box border px-3', 'border-pond bg-pond-light font-bold text-pond' => $name === $page, 'border-line' => $name !== $page])>{{ t('nav.'.$label) }}@if ($name === 'trips')<x-count :n="$toCheck" />@endif</a>
                @endforeach
            </nav>
        @endif

        {{ $slot }}

        <form method="post" action="{{ route('logout') }}" class="mt-auto flex items-center justify-between gap-3 px-4 py-3 lg:hidden">
            @csrf
            <span class="text-slate">{{ $user->name }}</span>
            <button class="min-h-10 px-1 font-semibold text-pond">{{ t('logout') }}</button>
        </form>
        {{ $footer ?? '' }}
    </div>
</div>
<nav aria-label="{{ t('nav.main') }}" class="bottom-menu fixed inset-x-0 bottom-0 z-[1000] flex h-16 border-t border-line bg-white lg:hidden">
    @foreach ($menu as $key => [$icon, $route])
        <a href="{{ route($route) }}" @class(['relative flex flex-1 flex-col items-center justify-center border-t-4 text-[13px] leading-snug', 'border-pond font-bold text-pond' => $key === $section, 'border-transparent text-slate' => $key !== $section])>
            <x-icon :name="$icon" size="22" />{{ t('nav.'.$key) }}
            @if ($key === 'delivery')<x-count :n="$toCheck" class="absolute top-0.5 left-1/2 ml-2" />@elseif ($key === 'requests')<x-count :n="$waiting" text="requests.waiting_n" class="absolute top-0.5 left-1/2 ml-2" />@endif
        </a>
    @endforeach
</nav>
<x-toast />
{{ $dialogs ?? '' }}
</x-base>
