<x-trip-page :title="t('mine.title')" live>
    <x-slot:action>
        <form method="post" action="{{ route('logout') }}" class="flex items-center gap-3">@csrf<b>{{ auth()->user()->name }}</b><button class="btn btn-2 btn-small">{{ t('logout') }}</button></form>
    </x-slot:action>
    @forelse ($trips as $trip)
        @php($go = $trip->settlement?->status === 'declined' && $trip->stage === 'delivering' ? 'declined' : $trip->stage)
        <article class="flex flex-col gap-3">
            <div class="overflow-hidden rounded-box border-2 border-ink bg-white">
                <div class="px-4 py-3.5"><h2 class="text-[28px] leading-tight">{{ $trip->area->name }}</h2><p class="text-[19px] font-semibold">{{ $trip->slotLabel() }}</p></div>
                <div class="flex items-center justify-between border-t border-line px-4 py-2.5"><span class="text-[17px]">{{ t('mine.orders') }}</span><b class="text-[30px] leading-tight">{{ t('count', ['n' => $trip->orders_count]) }}</b></div>
                <div class="flex items-center justify-between border-t border-line px-4 py-2.5"><span class="text-[17px]">{{ t('mine.cash') }}</span><b class="text-[30px] leading-tight">{{ taka($trip->cash()) }}</b></div>
            </div>
            @if ($trip->stage === 'collecting')<p class="text-[17px]">{{ t('mine.count') }}</p>@endif
            @if ($trips->count() > 1)<a href="{{ $trip->nextPage() }}" class="btn min-h-14 text-[18px]">{{ t('mine.go.'.$go) }}</a>@endif
        </article>
    @empty
        <x-empty :title="t('mine.none')" :help="t('mine.none_help')" />
    @endforelse
    @if ($trips->count() === 1)<x-slot:footer><a href="{{ $trip->nextPage() }}" class="btn min-h-14 text-[18px]">{{ t('mine.go.'.$go) }}</a></x-slot:footer>
    @endif
</x-trip-page>
