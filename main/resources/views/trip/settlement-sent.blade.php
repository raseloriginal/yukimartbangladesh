@php
    $declined = $trip->stage === 'delivering';
    $s = $settlement;
@endphp
<x-trip-page :title="t('settle.title')" :help="$trip->label()" :back="route('trips.mine')" live>
    @if ($declined)
        <x-notice :title="t('settle.back')"><p>{{ t('settle.wrote') }}</p></x-notice>
        <p class="card px-4 py-3.5 text-[18px] font-semibold break-words">{{ $last->note }}</p>
    @else
        <x-notice icon="clock" :title="t('settle.waiting')"><p>{{ t('settle.waiting_help', ['time' => clock_part($last->created_at)]) }}</p></x-notice>
    @endif
    <div class="card"><x-total-row :label="t('sum.payable_plain')">{{ taka($s->payable) }}</x-total-row><x-total-row :label="t('sum.cash')">{{ taka($s->cash_in_hand) }}</x-total-row></div>
    <x-result box :difference="$s->difference" :note="$s->difference > 0 ? t('settle.on_your_name') : ($s->difference < 0 ? t('settle.over_help') : null)" />
    <x-slot:footer>
        @if ($declined)
            <a href="{{ route('trip.settlement', [$trip->id, 'edit' => 1]) }}" class="btn min-h-14 text-[18px]">{{ t('settle.fix') }}</a>
        @else
            <a href="tel:{{ auth()->user()->partner->phone }}" class="btn btn-2 min-h-14"><x-icon name="phone" />{{ t('settle.call') }}</a>
            <form data-ajax method="post" action="{{ route('trip.withdraw', $trip->id) }}" class="flex flex-col gap-2"><x-error /><button class="min-h-12 font-semibold text-pond underline">{{ t('settle.fix') }}</button></form>
        @endif
    </x-slot:footer>
</x-trip-page>
