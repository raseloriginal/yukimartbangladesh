{{-- The supplier's frame: read-only, made for a phone. --}}
@props(['title', 'page', 'help' => null])
@php($user = auth()->user())
<x-base :$title live>
<div class="mx-auto flex min-h-dvh max-w-[560px] flex-col bg-mist lg:border-x lg:border-line">
    <header class="sticky top-0 z-[900] flex items-center gap-3 border-b border-line bg-white px-4 py-2.5">
        <div class="min-w-0 flex-1"><h1 class="text-[22px]! leading-snug">{{ $title }}</h1>@if ($help)<p class="text-[15px] text-slate">{{ $help }}</p>@endif</div>
        <a href="tel:{{ $user->partner->phone }}" aria-label="{{ t('call') }}" class="btn btn-2 btn-icon h-14 w-14"><x-icon name="phone" size="24" /></a>
    </header>
    <main class="flex flex-1 flex-col gap-5 px-4 py-5">{{ $slot }}</main>
    <form method="post" action="{{ route('logout') }}" class="flex items-center justify-between gap-3 px-4 py-3">
        @csrf
        <span class="text-slate">{{ phone_label($user->phone) }}</span>
        <button class="min-h-11 px-1 font-semibold text-pond">{{ t('logout') }}</button>
    </form>
    <nav aria-label="{{ t('nav.main') }}" class="sticky bottom-0 z-[900] flex h-[68px] flex-none border-t border-line bg-white">
        @foreach (['home' => ['cash', 'supplier'], 'history' => ['list', 'supplier.history'], 'products' => ['tag', 'supplier.products']] as $key => [$icon, $route])
            <a href="{{ route($route) }}" @if ($key === $page) aria-current="page" @endif @class(['flex flex-1 flex-col items-center justify-center border-t-4 text-[15px] leading-snug', 'border-pond font-bold text-pond' => $key === $page, 'border-transparent text-slate' => $key !== $page])>
                <x-icon :name="$icon" size="22" />{{ t('supplier.nav.'.$key) }}
            </a>
        @endforeach
    </nav>
</div>
</x-base>
