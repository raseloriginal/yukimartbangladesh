{{-- How many things wait: settlements for the partner, orders for the admin. --}}
@props(['n', 'text' => 'trips.to_check'])
@if ($n)<span {{ $attributes->class('ml-2 inline-flex min-w-6 items-center justify-center rounded-full bg-marigold px-1.5 text-[13px] leading-5 font-bold text-ink') }}>{{ $n }}<span class="sr-only">{{ t($text, ['n' => $n]) }}</span></span>@endif
