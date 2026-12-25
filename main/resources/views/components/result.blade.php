{{-- Short, over or equal: + is short, - is over. A chip, or a large box with a note. --}}
@props(['difference', 'box' => false, 'note' => null, 'hidden' => false])
@php
    [$key, $tone, $icon, $colors] = match (true) {
        $difference > 0 => ['short', 'bad', 'down', 'bg-red-light text-red'],
        $difference < 0 => ['over', 'over', 'up', 'bg-blue-light text-blue'],
        default => ['equal', 'good', 'check-circle', 'bg-green-light text-green'],
    };
@endphp
@if ($box)
    <div data-result="{{ $key }}" @if ($hidden) hidden @endif {{ $attributes->class(['flex items-center gap-3 rounded-box px-4 py-2.5', $colors]) }}>
        <x-icon :name="$icon" size="22" /><span class="flex-1"><b class="text-[18px]">{{ t('result.'.$key) }}</b>@if ($note)<span class="block text-[14px] font-semibold">{{ $note }}</span>@endif</span>
        <b class="text-[28px] leading-tight" data-difference>{{ taka(abs($difference)) }}</b>
    </div>
@else
    <x-chip :$tone :$icon>{{ t('result.'.$key) }}{{ $difference ? ' '.taka(abs($difference)) : '' }}</x-chip>
@endif
