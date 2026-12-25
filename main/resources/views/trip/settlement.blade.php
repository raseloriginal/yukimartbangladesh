<x-trip-page :title="t('settle.title')" :help="$trip->label()" :back="route('trip.deliveries', $trip->id)" live>
    <section class="flex flex-col gap-2"><h2 class="text-[20px]">{{ t('settle.orders') }}</h2><x-order-sum :$totals /></section>
    <form id="settle" data-ajax data-settle="{{ json_encode(['base' => $totals->payable + $totals->otherExpense, 'outside' => $totals->outside]) }}" method="post" action="{{ route('trip.settlement', $trip->id) }}" class="flex flex-col gap-5" novalidate>
        <input type="hidden" name="seen_payable" value="{{ $totals->payable }}">
        <x-big-money name="other" :label="t('settle.other')" :value="$totals->otherExpense ? intdiv($totals->otherExpense, 100) : ''" />
        <x-field name="why" :label="t('settle.why')" maxlength="200" :value="$totals->otherNote" />
        <section class="flex flex-col gap-2"><h2 class="text-[20px]">{{ t('settle.how_much') }}</h2><x-settlement-sum :$totals live /></section>
        <x-big-money name="cash" :label="t('settle.cash')" :value="$settlement ? intdiv($settlement->cash_in_hand, 100) : ''" />
        <div data-results><x-result box hidden :difference="1" :note="t('settle.on_your_name')" /><x-result box hidden :difference="-1" :note="t('settle.over_help')" /><x-result box hidden :difference="0" /></div>
        <x-error />
    </form>
    <section>
        <h2 class="mb-2 text-[18px]">{{ t('settle.correct') }}</h2>
        <a href="{{ route('trip.deliveries', $trip->id) }}" class="flex min-h-12 items-center border-t border-line font-semibold text-pond underline">{{ t('settle.correct_payments') }}</a>
        @if ($totals->returned)<a href="{{ route('trip.returns', $trip->id) }}" class="flex min-h-12 items-center border-t border-line font-semibold text-pond underline">{{ t('settle.correct_returns') }}</a>@endif
        @foreach ($bought as $g)<button type="button" data-open="outside-fix" data-action="{{ route('trip.outside.correct', [$trip->id, $g->id]) }}" data-fill="{{ json_encode(['paid' => intdiv($g->outsidePaid, 100), 'what' => $products[$g->id]->name.' '.t('count', ['n' => $g->outside])]) }}" class="flex min-h-12 w-full items-center border-t border-line font-semibold text-pond underline">{{ t('settle.correct_outside', ['name' => $products[$g->id]->name]) }}</button>@endforeach
    </section>
    <x-slot:footer><button form="settle" class="btn min-h-14 text-[18px]">{{ t('settle.send') }}</button></x-slot:footer>
    <x-slot:dialogs><x-outside-fix /></x-slot:dialogs>
</x-trip-page>
