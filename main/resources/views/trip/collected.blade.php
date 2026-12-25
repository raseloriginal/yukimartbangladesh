@php
    $left = $goods->filter(fn ($g) => $g->remaining());
    $extra = $goods->contains(fn ($g) => $g->leftoverForPoints());
    $label = fn ($counts) => $counts->filter()->map(fn ($n, $id) => $products[$id]->name.' '.t('count', ['n' => $n]))->implode(', ');
@endphp
<x-trip-page :title="t('collected.title')" :help="$trip->label()" :back="route('trip.collect', $trip->id)" live>
    @if ($left->isNotEmpty())
        <section class="flex flex-col gap-3"><h2 class="text-[20px]">{{ t('collect.needed') }}</h2><x-needed :goods="$left" :$products /></section>
    @elseif ($extra)
        <x-notice :title="t('collect.extra_title')"><p>{{ t('collect.extra_help') }}</p></x-notice>
    @else
        <x-notice tone="good" icon="check-circle" :title="t('collected.all')"><p>{{ $label($goods->map->collected()) }}</p></x-notice>
    @endif
    @if ($goods->contains(fn ($g) => $g->collected()))
        <section>
            <h2 class="mb-3 text-[20px]">{{ t($left->isEmpty() ? 'collected.by_shop' : 'collect.taken') }}</h2>
            @foreach ($points as $point)
                <div class="flex justify-between gap-3 border-t border-line py-2.5"><span><b class="text-[17px]">{{ $point->name }}</b><span class="block">{{ $label($goods->map(fn ($g) => $g->got[$point->id] ?? 0)) }}</span></span>
                    <span class="text-right"><b class="text-[18px]">{{ taka($goods->sum(fn ($g) => $g->cost[$point->id] ?? 0)) }}</b><span class="block text-[14px] text-slate">{{ t($point->kind === 'own_store' ? 'collected.own' : 'collected.partner_pays') }}</span></span></div>
            @endforeach
            @foreach ($goods->filter(fn ($g) => $g->outside) as $g)
                <div class="flex justify-between gap-3 border-t border-line py-2.5"><span><b class="text-[17px]">{{ t('collect.outside') }}</b><span class="block">{{ $products[$g->id]->name }} {{ t('count', ['n' => $g->outside]) }}</span>
                    <button type="button" data-open="outside-fix" data-action="{{ route('trip.outside.correct', [$trip->id, $g->id]) }}" data-fill="{{ json_encode(['paid' => intdiv($g->outsidePaid, 100), 'what' => $products[$g->id]->name.' '.t('count', ['n' => $g->outside])]) }}" class="min-h-10 font-semibold text-pond underline">{{ t('settle.fix_amount') }}</button></span>
                    <span class="text-right"><b class="text-[18px]">{{ taka($g->outsidePaid) }}</b><span class="block text-[14px] text-slate">{{ t('collected.cash_paid') }}</span></span></div>
            @endforeach
        </section>
    @endif
    <x-slot:footer>
        <form data-ajax method="post" action="{{ route('trip.collected', $trip->id) }}" class="flex flex-col gap-2.5"><x-error /><button @disabled($left->isNotEmpty() || $extra) class="btn min-h-14 text-[18px]">{{ t('collected.complete') }}</button></form>
        @if ($left->isNotEmpty())<p class="text-center">{{ t('collected.first', ['goods' => $label($left->map->remaining())]) }}</p>@endif
        @if ($left->isNotEmpty() || $extra)<a href="{{ route('trip.collect', $trip->id) }}" class="btn btn-2 min-h-14">{{ t('collected.back') }}</a>@endif
    </x-slot:footer>
    <x-slot:dialogs><x-outside-fix /></x-slot:dialogs>
</x-trip-page>
