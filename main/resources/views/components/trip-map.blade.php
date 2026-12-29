{{-- Points on a map, with the delivery man in the middle of it. trip-map.js draws the pins from these templates. --}}
@props(['points', 'kind'])
@php
    $shapes = [
        'supplier' => ['M22 2L41 12V32L30 38 22 50 14 38 3 32V12Z', 'M12 18L14 11H30L32 18M12 18Q14.5 22 17 18 19.5 22 22 18 24.5 22 27 18 29.5 22 32 18M14 22V30H30V22'],
        'own_store' => ['M5 3H39Q41 3 41 5V38Q41 40 39 40H29L22 50 15 40H5Q3 40 3 38V5Q3 3 5 3Z', 'M12 14H32V20H12ZM14 20V31H30V20M19 25H25'],
        'home' => ['M22 50C8 34 4 27 4 20a18 18 0 0 1 36 0c0 7-4 14-18 30Z', 'M12 21L22 12 32 21M15 19V29H29V19'],
        'done' => ['', 'M13 21L20 28 32 14'],
    ];
@endphp
<div data-trip-map="{{ $kind }}" data-points="{{ json_encode($points) }}" data-key="{{ config('app.google_maps_key') }}" class="relative">
    <div data-canvas role="application" aria-label="{{ t('map.label') }}" {{ $attributes->class('z-0 w-full bg-[#e2eae7]') }}></div>
    @foreach ($shapes as $name => [$shape, $mark])<template data-shape="{{ $name }}" data-d="{{ $shape }}" data-mark="{{ $mark }}"></template>@endforeach
    <template data-me><span class="flex flex-col items-center"><svg width="44" height="44" viewBox="0 0 44 44"><circle cx="22" cy="22" r="20" fill="#1F5FBF" stroke="#fff" stroke-width="3"/><path d="M22 11L30 31 22 26 14 31Z" fill="#fff"/></svg><b class="rounded bg-white px-2 text-[14px]">{{ t('js.you') }}</b></span></template>
    <button type="button" data-locate aria-label="{{ t('collect.my_place') }}" class="absolute right-4 bottom-12 z-[500] flex size-12 items-center justify-center rounded-box border border-line bg-white"><x-icon name="locate" size="24" /></button>
</div>
