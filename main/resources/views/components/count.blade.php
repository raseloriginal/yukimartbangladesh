{{-- How many settlements wait for the partner. --}}
@props(['n'])
@if ($n)<span {{ $attributes->class('ml-2 inline-flex min-w-6 items-center justify-center rounded-full bg-marigold px-1.5 text-[13px] leading-5 font-bold text-ink') }}>{{ $n }}<span class="sr-only">{{ t('trips.to_check', ['n' => $n]) }}</span></span>@endif
