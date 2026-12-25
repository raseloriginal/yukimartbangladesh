@php
    [$placed, $unplaced] = $left->partition(fn ($o) => $o->lat !== null);
    $map = $placed->map(fn ($o) => ['id' => $o->id, 'name' => $o->name, 'kind' => 'home', 'lat' => $o->lat, 'lng' => $o->lng, 'needed' => true, 'note' => '', 'url' => route('trip.order', [$trip->id, $o->id])])->values();
@endphp
<x-trip-page :title="t('deliveries.title')" :help="t('deliveries.left', ['n' => $left->count()]).', '.$trip->label()" :back="route('trips.mine')" live full>
    @if ($map->isNotEmpty())<div data-with-gps><x-trip-map kind="deliver" :points="$map" class="h-[38dvh] min-h-[240px]" /></div>@endif
    <div class="flex flex-col gap-5 px-4 py-4">
        @if ($map->isNotEmpty())
            <div data-no-gps hidden><x-notice :title="t('deliveries.gps_off')"><p>{{ t('deliveries.gps_off_help') }}</p></x-notice></div>
            <p data-gps-wait>{{ t('deliveries.gps_wait') }}</p>
            <div data-chosen hidden class="flex items-center justify-between gap-3"><div class="min-w-0"><div data-chosen-away></div><b data-chosen-name class="text-[22px]"></b></div><a data-chosen-url href="#" class="btn btn-2 min-h-14">{{ t('deliveries.see') }}</a></div>
            <section data-next><h2 data-with-gps class="mb-2 text-[18px]">{{ t('deliveries.next') }}</h2><div data-stops>@foreach ($placed as $order)<x-stop :$order :$trip data-stop="{{ $order->id }}" />@endforeach</div></section>
        @endif
        @if ($unplaced->isNotEmpty())
            <section><h2 class="mb-2 text-[18px]">{{ t('deliveries.no_location') }}</h2>@foreach ($unplaced as $order)<x-stop :$order :$trip />@endforeach</section>
        @endif
        @if ($left->isEmpty())<x-notice tone="good" icon="check-circle" :title="t('deliveries.all_done')" />@endif
        @if ($finished->isNotEmpty())
            <section><h2 class="mb-2 text-[18px]">{{ t('deliveries.finished') }}</h2>
                @foreach ($finished as $order)<a href="{{ route('trip.order', [$trip->id, $order->id]) }}" class="flex min-h-14 items-center justify-between gap-3 border-t border-line py-2.5"><b class="text-[17px]">{{ $order->name }}</b><x-status :status="$order->status" /></a>@endforeach</section>
        @endif
    </div>
    <x-slot:footer>
        @if ($left->isEmpty())<a href="{{ route($returnsDone ? 'trip.settlement' : 'trip.returns', $trip->id) }}" class="btn min-h-14 text-[18px]">{{ t($returnsDone ? 'deliveries.to_settlement' : 'deliveries.to_returns') }}</a>
        @elseif ($map->isNotEmpty())
            <a data-directions hidden href="#" target="_blank" rel="noopener" class="btn min-h-14 text-[18px]">{{ t('deliveries.directions') }}</a>
            <p data-gps-error role="alert" hidden class="font-semibold text-red">{{ t('js.gps_blocked') }}</p>
            <button type="button" data-gps-on hidden class="btn min-h-14 text-[18px]">{{ t('deliveries.gps_on') }}</button>
        @endif
    </x-slot:footer>
</x-trip-page>
