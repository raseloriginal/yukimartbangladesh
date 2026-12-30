@php
    $left = $goods->filter(fn ($g) => $g->remaining());
    $extra = $points->where('extra', true);
    $map = $points->map(fn ($p) => ['id' => $p->point->id, 'name' => $p->point->name, 'kind' => $p->point->kind, 'lat' => $p->point->lat, 'lng' => $p->point->lng, 'needed' => $p->needed,
        'note' => $p->needed ? t('collect.has', ['goods' => $p->rows->filter(fn ($r) => $r->room > 0)->map(fn ($r) => $products[$r->id]->name)->implode(', ')]) : t('collect.taken')]);
@endphp
<x-trip-page :title="t('collect.title')" :help="$trip->label()" :back="route('trips.mine')" live full>
    <x-trip-map kind="collect" :points="$map" class="h-[46dvh] min-h-[260px]" />
    <section class="relative z-[1] -mt-3 flex flex-1 flex-col gap-3 rounded-t-[16px] bg-white px-4 pt-4 pb-4 shadow-[0_-2px_10px_rgba(20,35,42,.15)]">
        @if ($extra->isNotEmpty())
            <x-notice :title="t('collect.extra_title')"><p>{{ t('collect.extra_help') }}</p>
                <div class="mt-2 flex flex-wrap gap-2">@foreach ($extra as $p)<button type="button" data-sheet="{{ $p->point->id }}" class="btn btn-2 btn-small">{{ t('collect.give_back_to', ['name' => $p->point->name]) }}</button>@endforeach</div></x-notice>
        @endif
        @if ($left->isEmpty())
            <x-notice tone="good" icon="check-circle" :title="t('collect.nothing_needed')" />
        @else
            <h2 class="text-[20px]">{{ t('collect.needed') }}</h2>
            <x-needed :goods="$left" :$products />
            @if (! $points->contains('needed', true))<p>{{ t('collect.nobody_has') }}</p>@endif
        @endif
        @if ($packets->isNotEmpty())
            <h2 class="text-[20px]">{{ t('packets.title') }}</h2>
            <p>{{ t('packets.help') }}</p>
            @foreach ($packets as $id => $list)<x-packets :$trip :product="$products[$id]" :packets="$list" />@endforeach
        @endif
    </section>
    <x-slot:footer>
        @if ($left->isNotEmpty())
            <div class="flex gap-2.5"><a href="{{ route('trip.outside', $trip->id) }}" class="btn btn-2 flex-1 px-2">{{ t('collect.outside') }}</a><a href="{{ route('trip.collected', $trip->id) }}" class="btn btn-2 flex-1 px-2">{{ t('collect.summary') }}</a></div>
        @endif
        @if ($points->contains('needed', true))<button type="button" data-take class="btn min-h-14 text-[18px] whitespace-normal">{{ t('collect.take_from', ['name' => $points->firstWhere('needed', true)->point->name]) }}</button>
        @elseif ($left->isEmpty())<a href="{{ route('trip.collected', $trip->id) }}" class="btn min-h-14 text-[18px]">{{ t('collect.summary') }}</a>@endif
    </x-slot:footer>
    <x-slot:dialogs>
        @foreach ($points as $p)
            <x-dialog id="sheet-{{ $p->point->id }}" :title="$p->point->name">
                <form data-ajax data-again data-collect method="post" action="{{ route('trip.collect.save', [$trip->id, $p->point->id]) }}" class="flex flex-col gap-4" novalidate>
                    <button class="btn min-h-14 text-[18px]">{{ t('save') }}</button>
                    <x-error />
                    @foreach ($p->rows as $row)
                        @php($product = $products[$row->id])
                        <div data-goods="{{ json_encode(['saved' => $row->saved, 'savedCost' => $row->savedCost, 'price' => $row->price, 'lots' => $row->lots]) }}" class="flex flex-col gap-3 border-t border-line pt-4">
                            <div class="flex items-center gap-3">
                                <x-photo :$product size="size-16" />
                                <div class="min-w-0 flex-1"><b class="text-[18px]">{{ $product->name }}</b> {{ $product->unit }}
                                    @if ($row->price !== null)<div>{{ t('collect.cost', ['price' => taka($row->price)]) }}</div>@endif
                                    @if ($row->lots)<div class="text-[14px]">{{ t('collect.in_store', ['n' => $row->lots->sum('remaining')]) }}</div>@endif
                                    @if ($row->saved)<div class="text-[14px] text-slate">{{ t('collect.got', ['n' => $row->saved]) }}</div>@endif</div>
                                @if ($goods[$row->id]->remaining())<div class="rounded-box border border-marigold bg-marigold-light px-3 py-1 text-center text-[14px]">{{ t('collect.needed') }}<b class="block text-[22px] leading-tight">{{ t('count', ['n' => $goods[$row->id]->remaining()]) }}</b></div>@endif
                            </div>
                            @if (isset($packets[$row->id]))<x-packets :$trip :$product :packets="$packets[$row->id]" />@endif
                            @if ($row->extra)<p class="flex gap-2 font-semibold"><x-icon name="alert" class="mt-0.5" />{{ t('collect.extra', ['n' => $row->extra]) }}</p>@endif
                            <div class="flex items-center justify-between gap-3"><b>{{ t('collect.how_many') }}</b><x-stepper name="quantity[{{ $row->id }}]" :value="$row->saved + $row->room - $row->extra" :max="$row->saved + $row->room" :label="$product->name" /></div>
                            <x-error for="quantity[{{ $row->id }}]" />
                            <div data-sum class="flex justify-between text-[17px]"><span></span><b></b></div>
                            <input type="hidden" name="before[{{ $row->id }}]" value="{{ $row->saved }}">
                            @if ($p->point->kind === 'supplier')<input type="hidden" name="price[{{ $row->id }}]" value="{{ $row->price }}">@endif
                        </div>
                    @endforeach
                </form>
            </x-dialog>
        @endforeach
    </x-slot:dialogs>
</x-trip-page>
