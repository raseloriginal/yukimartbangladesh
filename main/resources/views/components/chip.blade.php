{{-- A colour always comes with an icon and a word. --}}
@props(['tone', 'icon'])
@php
    $tones = [
        'new' => 'bg-marigold text-ink', 'soft' => 'bg-pond-light text-pond', 'solid' => 'bg-pond text-white', 'good' => 'bg-green-light text-green',
        'bad' => 'bg-red-light text-red', 'part' => 'bg-marigold-light text-ink', 'over' => 'bg-blue-light text-blue', 'off' => 'bg-pale text-slate',
    ];
@endphp
<span {{ $attributes->class(['inline-flex min-h-7 items-center gap-1.5 rounded-box px-2.5 text-[15px] font-bold whitespace-nowrap', $tones[$tone]]) }}><x-icon :name="$icon" size="18" />{{ $slot }}</span>
