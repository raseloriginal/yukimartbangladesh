<x-trip-page :title="t('door.less')" :help="$order->name.', '.t('orders.number', ['n' => $order->number])" :back="route('trip.order', [$trip->id, $order->id])">
    <div data-less="{{ json_encode(['delivery' => $order->delivery_cost, 'discount' => $order->discount, 'total' => $order->total]) }}" class="flex flex-col gap-5">
        @foreach ($order->items as $item)
            <div data-item data-price="{{ $item->price }}" data-quantity="{{ $item->quantity }}" class="flex flex-col gap-3 border-b border-line pb-4">
                <div class="flex items-center gap-3"><x-photo :product="$item->product" size="size-16" /><span class="flex-1 text-[18px]"><b>{{ $item->product->name }}</b> {{ $item->product->unit }}<span class="block text-[15px]">{{ t('door.was', ['n' => $item->quantity]) }}, {{ taka($item->price) }}</span></span></div>
                <div class="flex items-center justify-between gap-3"><b>{{ t('door.took') }}</b><x-stepper name="taken[{{ $item->product_id }}]" :value="$item->quantity" :max="$item->quantity" :label="$item->product->name" /></div>
                <div class="flex justify-between"><span>{{ t('door.goes_back') }}</span><b data-back>{{ t('count', ['n' => 0]) }}</b></div>
            </div>
        @endforeach
        @if ($order->discount)<div data-coupon-lost hidden><x-notice :title="t('door.coupon_lost')"><p>{{ t('door.coupon_lost_help', ['amount' => taka($order->discount)]) }}</p></x-notice></div>@endif
        <div class="card">
            <x-total-row :label="t('door.goods')"><span data-goods-total></span></x-total-row>
            @if ($order->discount)<div data-coupon><x-total-row :label="t('door.coupon')">{{ taka($order->discount) }}</x-total-row></div>@endif
            <x-total-row :label="t('door.delivery')">{{ $order->delivery_cost ? taka($order->delivery_cost) : t('js.free') }}</x-total-row>
            <x-total-row :label="t('door.old_due')">{{ taka($ask->old) }}</x-total-row>
            <div class="flex border-t-4 border-double border-ink"><b class="flex flex-1 items-center px-4 text-[18px]">{{ t('door.to_take') }}</b><b data-less-total class="w-[148px] border-l border-line px-4 py-1.5 text-right text-[28px]"></b></div>
        </div>
        <p data-none hidden role="alert" class="flex gap-2 font-semibold text-red"><x-icon name="alert" class="mt-0.5" />{{ t('door.none_help') }}</p>
    </div>
    <x-slot:footer><button type="button" data-open="pay" data-less-go class="btn min-h-14 text-[18px]">{{ t('door.deliver') }}</button></x-slot:footer>
    <x-slot:dialogs><x-pay-dialog :$order :$trip :$ask /></x-slot:dialogs>
</x-trip-page>
