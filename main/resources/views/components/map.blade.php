@props(['kind' => 'supplier', 'lat' => null, 'lng' => null, 'pick' => false, 'center' => [24.3745, 88.6042]])
@php
    $pins = [
        'supplier' => ['M22 2L41 12V32L30 38 22 50 14 38 3 32V12Z', 'M12 18L14 11H30L32 18M12 18Q14.5 22 17 18 19.5 22 22 18 24.5 22 27 18 29.5 22 32 18M14 22V30H30V22'],
        'office' => ['M22 2L42 18H38V40H28L22 50 16 40H6V18H2Z', 'M14 22H18M26 22H30M14 29H18M26 29H30M19 40V34H25V40'],
        'own_store' => ['M5 3H39Q41 3 41 5V38Q41 40 39 40H29L22 50 15 40H5Q3 40 3 38V5Q3 3 5 3Z', 'M12 14H32V20H12ZM14 20V31H30V20M19 25H25'],
    ];
@endphp
<div data-map data-tiles="{{ config('app.map_tile_url') }}" data-center="{{ json_encode($center) }}" @if ($pick) data-pick @else data-lat="{{ $lat }}" data-lng="{{ $lng }}" @endif class="flex flex-col gap-2">
    <div data-canvas role="application" aria-label="{{ t('map.label') }}" class="z-0 h-[200px] w-full rounded-box border border-line bg-[#e2eae7]"></div>
    <template><svg width="44" height="52" viewBox="0 0 44 52"><path d="{{ $pins[$kind][0] }}" fill="#0F4C5C" stroke="#FFFFFF" stroke-width="2.5" stroke-linejoin="round"/><path d="{{ $pins[$kind][1] }}" fill="none" stroke="#FFFFFF" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg></template>
    @if ($pick)
        <input type="hidden" name="lat"><input type="hidden" name="lng">
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
            <button type="button" data-here class="btn btn-2 btn-small"><x-icon name="locate" />{{ t('map.here') }}</button>
            <span data-chosen hidden class="flex items-center gap-1.5 font-semibold text-green"><x-icon name="check-circle" />{{ t('map.chosen') }}</span>
        </div>
        <p data-gps-error role="alert" hidden class="font-semibold text-red"></p>
        <x-error for="lat" />
    @endif
</div>
