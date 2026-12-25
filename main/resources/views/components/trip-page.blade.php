{{-- The frame of the delivery man's pages and of the customer's bag, checkout and orders: made for one hand on a phone. The main button is always at the bottom. --}}
@props(['title', 'help' => null, 'back' => null, 'live' => false, 'full' => false, 'entry' => 'app'])
<x-base :$title :$live :$entry>
<div class="mx-auto flex min-h-dvh max-w-[560px] flex-col bg-mist lg:border-x lg:border-line">
    <header class="sticky top-0 z-[900] flex min-h-[64px] items-center gap-1 border-b border-line bg-white py-2 pr-4 pl-2">
        @if ($back)<a href="{{ $back }}" aria-label="{{ t('mine.back') }}" class="flex size-12 flex-none items-center justify-center"><x-icon name="back" size="26" width="2.5" /></a>@endif
        <div @class(['min-w-0 flex-1', 'pl-2' => ! $back])><h1 class="text-[22px]! leading-snug">{{ $title }}</h1>@if ($help)<p class="text-[15px] text-slate">{{ $help }}</p>@endif</div>
        {{ $action ?? '' }}
    </header>
    <main @class(['flex flex-1 flex-col', 'gap-5 px-4 py-5' => ! $full])>{{ $slot }}</main>
    @isset($footer)<footer class="sticky bottom-0 z-[900] flex flex-col gap-2.5 border-t border-line bg-white px-4 py-3">{{ $footer }}</footer>@endisset
</div>
<x-toast />
{{ $dialogs ?? '' }}
</x-base>
