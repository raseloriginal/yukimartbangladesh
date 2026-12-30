{{-- What to have weighed out, one packet for each order. The ticks are only kept on this phone. --}}
@props(['trip', 'product', 'packets'])
<div class="card rows">
    <div class="flex items-center justify-between gap-3 bg-mist px-3 py-2"><b>{{ $product->name }}: {{ t('packets.total', ['size' => App\Services\Packets::total($product, $packets)]) }}</b><span class="flex-none font-semibold">{{ t('packets.count', ['n' => $packets->count()]) }}</span></div>
    @foreach ($packets as $packet)
        <label class="flex min-h-12 items-center gap-3 px-3 py-1.5">
            <input type="checkbox" data-packed="{{ $trip->id }}-{{ $product->id }}-{{ $packet->order_id }}" class="size-6 flex-none accent-pond">
            <span class="flex min-w-0 flex-1 flex-col"><b>{{ t('packets.no', ['n' => $packet->no]) }}</b><span class="truncate text-[14px] text-slate">{{ $packet->name }}, {{ t('orders.number', ['n' => $packet->number]) }}</span></span>
            <b class="flex-none text-[20px]">{{ $packet->size }}</b>
        </label>
    @endforeach
</div>
