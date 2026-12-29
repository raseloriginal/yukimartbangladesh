@php
    $partner = auth()->user()->isPartner();
    $total = $orders->sum('total');
    $ids = $chosen->pluck('id');
    // Tapping an area adds it, tapping it again takes it out. One always stays.
    $tap = fn ($a) => route('dispatch', ['date' => $date, 'slot' => $slot?->id, 'areas' => ($ids->contains($a->id) ? $ids->diff([$a->id]) : $ids->concat([$a->id]))->join(',') ?: $a->id]);
    $shapes = $areas->map(fn ($a) => ['name' => $a->name, 'boundary' => $a->boundary, 'chosen' => $ids->contains($a->id),
        'count' => isset($counts[$a->id]) ? t('dispatch.orders', ['n' => $counts[$a->id]]) : t('dispatch.no_orders'),
        'url' => $tap($a)]);
    $waiting = $areas->whereIn('id', $counts->keys())->pluck('id');
@endphp
<x-panel :title="t('dispatch.title')" :help="t('dispatch.help')" section="delivery" page="dispatch" live>
    <main class="flex flex-col gap-4 p-4 lg:px-8 lg:py-4">
        @if (! $slot || $chosen->isEmpty())
            <x-empty :title="t($slot ? 'settings.no_areas' : 'dispatch.no_slots')" />
        @else
            <form action="{{ route('dispatch') }}" class="grid grid-cols-2 gap-3 lg:flex">
                <input type="hidden" name="areas" value="{{ $ids->join(',') }}">
                <x-field name="date" :label="t('dispatch.day')" data-auto-submit>@foreach ($days as $day)<option value="{{ $day }}" @selected($day === $date)>{{ day_label($day) }}, {{ day_label($day, false) }}</option>@endforeach</x-field>
                <x-field name="slot" :label="t('dispatch.slot')" data-auto-submit>@foreach ($slots as $s)<option value="{{ $s->id }}" @selected($s->id === $slot->id)>{{ $s->label() }}</option>@endforeach</x-field>
            </form>
            <div class="grid gap-5 lg:grid-cols-[minmax(0,2fr)_minmax(320px,1fr)]">
                <div data-areas="{{ json_encode($shapes) }}" data-tiles="{{ config('app.map_tile_url') }}" role="application" aria-label="{{ t('map.label') }}" class="-mx-4 h-[260px] bg-[#e2eae7] lg:mx-0 lg:h-[620px] lg:rounded-box lg:border lg:border-line z-0"></div>
                <section class="flex flex-col gap-4 self-start lg:rounded-box lg:border lg:border-line lg:bg-white lg:p-4">
                    <h2 class="text-[20px]">{{ $chosen->pluck('name')->join(', ') }}</h2>
                    @if ($areas->count() > 1)
                        <nav aria-label="{{ t('dispatch.areas') }}" class="flex flex-col gap-2"><span class="label">{{ t('dispatch.areas') }}</span><div class="flex flex-wrap gap-2">
                            @if ($waiting->count() > 1 && $waiting->diff($ids)->isNotEmpty())<a data-tap-area href="{{ route('dispatch', ['date' => $date, 'slot' => $slot->id, 'areas' => $waiting->join(',')]) }}" class="flex min-h-12 w-full items-center justify-center gap-1.5 rounded-box border-2 border-dashed border-pond px-3 font-semibold text-pond"><x-icon name="check" size="18" width="3" />{{ t('dispatch.all_waiting') }}</a>@endif
                            @foreach ($areas as $a)@php($on = $ids->contains($a->id))<a data-tap-area href="{{ $tap($a) }}" aria-label="{{ t($on ? 'dispatch.area_out' : 'dispatch.area_in', ['name' => $a->name]) }}" @class(['flex min-h-12 items-center gap-1.5 rounded-box border-2 px-3 font-semibold', 'border-pond bg-pond text-white' => $on, 'border-line bg-white' => ! $on])><x-icon :name="$on ? 'check' : 'plus'" size="18" width="3" />{{ $a->name }} ({{ $counts[$a->id] ?? 0 }})</a>@endforeach
                        </div></nav>
                    @endif
                    @if ($orders->isEmpty())
                        <p class="card px-4 py-3.5">{{ t('dispatch.none_here') }}</p>
                    @else
                        <div class="card rows">
                            @foreach ($orders as $order)
                                <a href="{{ route('orders.show', $order->id) }}" class="flex items-start justify-between gap-3 px-4 py-2"><span><b>{{ $order->name }}</b>@if ($chosen->count() > 1)<span class="block text-[14px] text-slate">{{ $order->area->name }}</span>@endif<span class="block text-[14px]">{{ $order->itemsLabel() }}</span></span><b>{{ taka($order->total) }}</b></a>
                            @endforeach
                            <div class="flex items-center justify-between border-t-4! border-double border-ink! px-4 py-1.5 font-bold"><span>{{ t('dispatch.total', ['n' => $orders->count()]) }}</span><span class="text-[22px]">{{ taka($total) }}</span></div>
                        </div>
                        @if ($men->isEmpty())
                            <x-notice :title="t('dispatch.no_men')" />
                        @else
                            <form id="dispatch" data-ajax method="post" action="{{ route('dispatch') }}" class="flex flex-col gap-4" novalidate>
                                @foreach (['date' => $date, 'slot_id' => $slot->id, 'seen_count' => $orders->count(), 'seen_total' => $total] as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                                @foreach ($ids as $id)<input type="hidden" name="area_ids[]" value="{{ $id }}">@endforeach
                                <x-field name="delivery_man_id" :label="t('dispatch.man')" data-man>
                                    @if ($men->count() > 1)<option value="">{{ t('dispatch.pick_man') }}</option>@endif
                                    @foreach ($men as $man)<option value="{{ $man->id }}" @if ($busy[$man->id] ?? 0) data-busy @endif>{{ $man->name }}</option>@endforeach
                                </x-field>
                                <div data-busy-note @if ($men->count() > 1 || ! ($busy[$men[0]->id] ?? 0)) hidden @endif><x-notice :title="t('dispatch.busy')"><p>{{ t('dispatch.busy_help') }}</p></x-notice></div>
                                <x-field name="opening_cash" :label="t('dispatch.cash')" money placeholder="৳" />
                                @if ($closesAt)
                                    <x-notice :title="t('dispatch.still_open')"><p>{{ t('dispatch.still_open_help', ['time' => ($closesAt->isToday() ? '' : day_label($closesAt).' ').clock($closesAt)]) }}</p></x-notice>
                                @endif
                                <x-error />
                                <button class="btn hidden min-h-14 text-[18px] lg:flex">{{ t('dispatch.go') }}</button>
                            </form>
                        @endif
                    @endif
                </section>
            </div>
        @endif
    </main>
    @if ($orders->isNotEmpty() && $men->isNotEmpty())
        <x-slot:footer><x-footer class="lg:hidden"><button form="dispatch" class="btn min-h-14 w-full text-[18px]">{{ t('dispatch.go') }}</button></x-footer></x-slot:footer>
    @endif
</x-panel>
