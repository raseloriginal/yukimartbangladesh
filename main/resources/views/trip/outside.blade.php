<x-trip-page :title="t('outside.title')" :help="$trip->label()" :back="route('trip.collect', $trip->id)" live>
    <form id="outside" data-ajax data-again data-outside method="post" action="{{ route('trip.outside', $trip->id) }}" class="flex flex-col gap-6" novalidate>
        <fieldset class="flex flex-col gap-2">
            <legend class="mb-2 text-[17px] font-bold">{{ t('outside.which') }}</legend>
            @foreach ($goods as $g)
                <label class="flex min-h-[72px] items-center gap-3 rounded-box border-2 border-line bg-white px-3 py-2 has-checked:border-pond">
                    <x-photo :product="$products[$g->id]" /><span class="flex-1 text-[18px]"><b>{{ $products[$g->id]->name }}</b> {{ $products[$g->id]->unit }}</span>
                    <input type="radio" name="product_id" value="{{ $g->id }}" data-quantity="{{ $g->remaining() }}" @checked($loop->first) class="size-6 accent-pond">
                    <input type="hidden" name="seen_quantity[{{ $g->id }}]" value="{{ $g->remaining() }}">
                </label>
            @endforeach
            @if ($goods->count() === 1)<p>{{ t('outside.only') }}</p>@endif
        </fieldset>
        <div class="flex flex-col gap-1.5"><b class="text-[17px]">{{ t('outside.how_many') }}</b>
            <div class="flex min-h-14 items-center gap-2 rounded-box bg-pale px-4"><x-icon name="lock" class="text-slate" /><span class="flex-1">{{ t('outside.all_needed') }}</span><b data-quantity class="text-[24px]">{{ t('count', ['n' => $goods->first()->remaining()]) }}</b></div></div>
        <x-big-money name="paid" :label="t('outside.paid')" />
        <div data-each hidden class="flex justify-between text-[17px]"><span>{{ t('outside.each') }}</span><b></b></div>
        <x-error />
    </form>
    <x-slot:footer><button form="outside" class="btn min-h-14 text-[18px]">{{ t('save') }}</button></x-slot:footer>
</x-trip-page>
