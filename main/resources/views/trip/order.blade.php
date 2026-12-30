@php($open = $order->status === 'out_for_delivery')
<x-trip-page :title="$order->name" :help="t('orders.number', ['n' => $order->number])" :back="route('trip.deliveries', $trip->id)">
    @unless ($open)<x-slot:action><x-status :status="$order->status" /></x-slot:action>
    @endunless
    <div class="flex items-start justify-between gap-3"><div class="min-w-0"><b class="text-[18px]">{{ $order->area->name }}, {{ $order->address }}</b><p>{{ $order->landmark }}</p></div><a href="tel:{{ $order->phone }}" aria-label="{{ t('call') }}" class="btn btn-2 size-14 flex-none px-0"><x-icon name="phone" size="24" /></a></div>
    @if ($order->lat !== null)
        <p class="flex items-center gap-1.5 font-semibold text-green"><x-icon name="check-circle" />{{ t('door.location_saved_chip') }}</p>
    @elseif ($open)
        <form data-ajax data-location method="post" action="{{ route('trip.location', [$trip->id, $order->id]) }}" class="flex flex-col gap-2.5 rounded-box border border-marigold bg-marigold-light p-3.5">
            <p>{{ t('door.save_location_help') }}</p><input type="hidden" name="lat"><input type="hidden" name="lng"><button class="btn btn-2 min-h-14">{{ t('door.save_location') }}</button><x-error />
        </form>
    @endif
    <div class="border-t border-line">
        @foreach ($order->items as $item)
            <div class="flex items-center gap-3 border-b border-line py-3"><x-photo :product="$item->product" size="size-16" /><span class="flex-1 text-[18px]"><b>{{ $item->product->name }}</b> {{ $item->product->unit }}@if (isset($packets[$item->product_id]))<span class="mt-0.5 block w-max rounded-box border border-marigold bg-marigold-light px-2 text-[15px] font-bold">{{ t('packets.no', ['n' => $packets[$item->product_id]]) }}</span>@endif @if ($item->taken !== null && $item->taken < $item->quantity)<span class="block text-[14px]">{{ t('door.was', ['n' => $item->quantity]) }}</span>@endif</span><b class="text-[30px]">{{ t('count', ['n' => $item->taken ?? $item->quantity]) }}</b></div>
        @endforeach
    </div>
    @if ($order->status === 'cancelled')
        <p class="card px-4 py-3"><b>{{ t('door.reason') }}:</b> {{ $order->cancel_reason }}</p>
    @else
        <div class="card">
            <x-total-row :label="t('door.this_order')">{{ taka($ask->order) }}</x-total-row>
            <x-total-row :label="t('door.old_due')">{{ taka($ask->old) }}</x-total-row>
            <div class="flex border-t-4 border-double border-ink"><b class="flex flex-1 items-center px-4 text-[18px]">{{ t('door.to_take') }}</b><b class="w-[148px] border-l border-line px-4 py-1.5 text-right text-[28px]">{{ taka($ask->total) }}</b></div>
            @unless ($open)<div class="flex justify-between border-t border-line px-4 py-2.5 text-[18px] font-bold"><span>{{ t('door.paid_was') }}</span><span>{{ taka($paid) }}</span></div>@endunless
        </div>
    @endif
    @if ($open)
        <div class="mt-auto flex justify-between gap-3"><a href="{{ route('trip.cancel', [$trip->id, $order->id]) }}" class="btn btn-danger"><x-icon name="close" />{{ t('door.cancel') }}</a><a href="{{ route('trip.less', [$trip->id, $order->id]) }}" class="btn btn-2">{{ t('door.less') }}</a></div>
        <x-slot:footer><button type="button" data-open="pay" class="btn min-h-14 text-[18px]"><x-icon name="check" />{{ t('door.deliver') }}</button></x-slot:footer>
    @elseif ($order->isDelivered())
        <x-slot:footer><button type="button" data-open="pay" class="btn btn-2 min-h-14 text-[18px]">{{ t('door.fix_payment') }}</button></x-slot:footer>
    @endif
    @if ($open || $order->isDelivered())<x-slot:dialogs><x-pay-dialog :$order :$trip :$ask :paid="$open ? null : $paid" /></x-slot:dialogs>
    @endif
</x-trip-page>
