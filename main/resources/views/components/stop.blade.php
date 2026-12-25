{{-- One customer in the delivery list. --}}
@props(['order', 'trip'])
<div {{ $attributes->class('relative flex items-center justify-between gap-3 border-t border-line py-3') }}>
    <a href="{{ route('trip.order', [$trip->id, $order->id]) }}" class="min-w-0 after:absolute after:inset-0"><b class="text-[18px]">{{ $order->name }}</b><span class="block">{{ $order->area->name }}, {{ $order->address }}</span><span class="block text-slate">{{ $order->landmark }}</span><span data-away class="block font-semibold"></span></a>
    <a href="tel:{{ $order->phone }}" aria-label="{{ t('call') }} {{ $order->name }}" class="btn btn-2 relative z-[1] size-14 flex-none px-0"><x-icon name="phone" size="24" /></a>
</div>
