<x-trip-page :title="t('returns.title')" :help="t('returns.help')" :back="route('trip.deliveries', $trip->id)">
    <form id="returns" data-ajax data-again data-returns method="post" action="{{ route('trip.returns', $trip->id) }}" class="flex flex-col gap-6" novalidate>
        @foreach ($goods as $g)
            @php($mine = $g->leftoverForPoints())
            <section data-product data-sum="{{ $mine }}" class="flex flex-col gap-3 border-b border-line pb-5 last:border-b-0">
                <input type="hidden" name="seen[{{ $g->id }}]" value="{{ $g->leftover() }}">
                <div class="flex items-center gap-3"><x-photo :product="$products[$g->id]" size="size-16" /><span class="flex-1 text-[18px]"><b>{{ $products[$g->id]->name }}</b> {{ $products[$g->id]->unit }}<span class="block text-[15px]">{{ $why[$g->id] ?? t('returns.order_changed') }}</span></span><b class="text-[30px]">{{ t('count', ['n' => $g->leftover()]) }}</b></div>
                @if ($mine)
                    <h2>{{ t('returns.where') }}</h2>
                    @foreach ($g->got as $point => $gave)
                        @continue(! $gave)
                        <div class="flex items-center justify-between gap-3 border-t border-line pt-3"><span><b class="text-[17px]">{{ $points[$point]->name }}</b><span class="block">{{ t('returns.gave', ['n' => $gave]) }}</span></span>
                            <x-stepper name="quantity[{{ $g->id }}][{{ $point }}]" :value="count(array_filter($g->got)) === 1 ? $mine : ($g->returned[$point] ?? 0)" :max="min($gave, $mine)" :label="$points[$point]->name" /></div>
                        <x-error for="quantity[{{ $g->id }}][{{ $point }}]" />
                    @endforeach
                    <p data-left-text hidden class="font-semibold"></p>
                    <x-error for="quantity[{{ $g->id }}]" />
                @endif
                @if ($n = $g->leftoverOutside())
                    <div class="flex gap-3 rounded-box border border-line bg-white px-4 py-3"><x-icon name="box" class="mt-0.5" /><div><b>{{ t('returns.outside', ['n' => $n]) }}</b><p>{{ $stores->isEmpty() ? t('returns.keep') : ($stores->count() === 1 ? t('returns.to_store', ['name' => $stores[0]->name]) : '') }}</p></div></div>
                @endif
            </section>
        @endforeach
        @if ($stores->count() > 1 && $goods->contains(fn ($g) => $g->leftoverOutside()))
            <x-field name="store" :label="t('returns.which_store')">@foreach ($stores as $store)<option value="{{ $store->id }}" @selected($goods->contains(fn ($g) => $g->outsideStore === $store->id))>{{ $store->name }}</option>@endforeach</x-field>
        @endif
        <x-error />
    </form>
    <x-slot:footer><button form="returns" data-returns-go class="btn min-h-14 text-[18px]">{{ t('save') }}</button><p data-returns-help hidden class="text-center"></p></x-slot:footer>
</x-trip-page>
