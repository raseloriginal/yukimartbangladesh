@php
    $editable = $order->isEditable();
    $rows = [
        t('orders.phone_label') => phone_label($order->phone),
        t('orders.area') => $order->area->name,
        t('orders.address') => $order->address,
        t('orders.landmark') => $order->landmark,
        t('orders.location') => t($order->lat !== null ? 'orders.location_saved' : 'orders.location_missing'),
        t('orders.due') => taka((int) $order->customer_due),
    ];
    $current = $order->delivery_date->toDateString().'_'.$order->slot_id;
    $config = [
        'products' => $products,
        'lines' => $order->items->map(fn ($i) => ['id' => $i->product_id, 'name' => $i->name, 'unit' => $i->unit, 'price' => $i->price, 'quantity' => $i->quantity, 'photo' => $i->product->photoUrl()]),
        'areaCost' => $order->area_cost, 'freeMin' => $freeMin,
        'coupon' => $order->coupon_code ? ['type' => $order->coupon_type, 'value' => $order->coupon_value, 'min' => $order->coupon_min] : null,
    ];
@endphp
<x-panel :title="$order->name" section="orders" page="orders" :back="route('orders')"
         :help="t('orders.number', ['n' => $order->number]).', '.t('orders.'.$order->source).', '.day_label($order->created_at).' '.clock($order->created_at)">
    <x-slot:action><x-status :status="$order->status" /><x-payment :$order /></x-slot:action>
    <main class="grid flex-1 content-start gap-6 p-4 lg:grid-cols-[minmax(0,1.13fr)_minmax(0,1fr)] lg:gap-8 lg:px-8 lg:py-4">
        <div class="flex flex-col gap-5">
            @if ($editable)
                <form id="order" data-ajax data-order method="post" action="{{ route('orders.update', $order->id) }}" class="flex flex-col gap-5" novalidate>
                    <section class="flex flex-col items-stretch gap-2.5">
                        <h2>{{ t('orders.products') }}</h2>
                        <x-order-lines />
                        <button type="button" data-more-products class="btn btn-2 self-start"><x-icon name="plus" width="3" />{{ t('orders.more_products') }}</button>
                        <div data-picker hidden><x-product-picker /></div>
                    </section>
                    <section class="flex flex-col gap-2.5">
                        <h2>{{ t('orders.cost') }}</h2>
                        <x-totals live>
                            <x-total-row :label="t('orders.goods')" live="goods" />
                            @if ($order->coupon_code)<x-total-row :label="t('orders.coupon', ['code' => $order->coupon_code])" live="discount" />@endif
                            <x-total-row :label="t('orders.delivery_cost')" live="delivery" />
                        </x-totals>
                    </section>
                    <x-error />
                </form>
            @else
                <section class="flex flex-col gap-2.5">
                    <h2>{{ t('orders.products') }}</h2>
                    <div class="card rows">
                        @foreach ($order->items as $item)
                            <div class="flex items-center gap-3 px-4 py-2">
                                <x-product-name :name="$item->name" :unit="$item->unit" :photo="$item->product->photoUrl()" size="size-12" />
                                <span class="ml-auto text-right">{{ taka($item->price) }} × {{ $item->quantity }}@if ($item->taken !== null && $item->taken !== $item->quantity)<b class="block text-[14px]">{{ t('orders.taken', ['n' => $item->taken]) }}</b>@endif</span>
                                <b class="w-20 text-right text-[17px]">{{ taka($item->price * $item->quantity) }}</b>
                            </div>
                        @endforeach
                    </div>
                </section>
                <section class="flex flex-col gap-2.5">
                    <h2>{{ t('orders.cost') }}</h2>
                    <x-totals :total="taka($order->total)">
                        <x-total-row :label="t('orders.goods')">{{ taka($order->subtotal) }}</x-total-row>
                        @if ($order->discount)<x-total-row :label="t('orders.coupon', ['code' => $order->coupon_code])">{{ taka($order->discount) }}</x-total-row>@endif
                        <x-total-row :label="t('orders.delivery_cost')">{{ $order->delivery_cost === 0 ? t('orders.free') : taka($order->delivery_cost) }}</x-total-row>
                    </x-totals>
                    @if ($order->final_total !== null && $order->final_total !== $order->total)<p class="flex justify-between px-4 text-[18px] font-bold"><span>{{ t('orders.new_total') }}</span>{{ taka($order->final_total) }}</p>@endif
                    @if ($order->cancel_reason)<p>{{ t('orders.cancel_reason') }}: <b>{{ $order->cancel_reason }}</b></p>@endif
                </section>
            @endif
        </div>
        <div class="flex flex-col gap-5">
            <a href="tel:{{ $order->phone }}" class="btn btn-2 min-h-14 text-[18px]"><x-icon name="phone" size="22" />{{ t('orders.call_number', ['phone' => phone_label($order->phone)]) }}</a>
            <section class="flex flex-col gap-2.5">
                <h2>{{ t('orders.customer') }}</h2>
                <dl class="card rows">
                    <div class="flex items-center gap-4 px-4 py-2"><dt class="w-[100px] flex-none text-slate">{{ t('orders.time') }}</dt><dd class="flex-1 font-semibold">{{ $order->slotLabel() }}</dd>
                        @if ($editable && ! $order->trip_id && $slots->isNotEmpty())<button type="button" data-open="slot" data-fill="{{ json_encode(['slot' => $slots->firstWhere('key', $current)['key'] ?? $slots->first()['key']]) }}" class="btn btn-2 btn-small">{{ t('change') }}</button>@endif</div>
                    @foreach ($rows as $label => $value)
                        <div class="flex gap-4 px-4 py-2.5"><dt class="w-[100px] flex-none text-slate">{{ $label }}</dt><dd class="flex-1 font-semibold">{{ $value }}</dd></div>
                    @endforeach
                </dl>
                @if ($order->hasNewAddress())
                    <form data-ajax method="post" action="{{ route('orders.save-address', $order->id) }}" class="flex flex-col items-start gap-2 rounded-box border border-marigold bg-marigold-light px-4 py-3">
                        <b class="flex items-center gap-2"><x-icon name="alert" />{{ t('orders.address_differs') }}</b>
                        <p>{{ t('orders.address_saved_is', ['address' => $order->customer->area->name.', '.$order->customer->address.', '.$order->customer->landmark]) }}</p>
                        <p>{{ t('orders.address_help') }}</p>
                        <x-error />
                        <button class="btn btn-2 btn-small">{{ t('orders.save_address') }}</button>
                    </form>
                @endif
            </section>
        </div>
    </main>
    @if ($editable)
        <x-slot:footer>
            <x-footer>
                <button type="button" data-open="cancel" class="btn btn-danger mr-auto"><x-icon name="close" />{{ t('orders.cancel') }}</button>
                <span class="hidden lg:block">{{ t($order->status === 'new' ? 'orders.confirm_help' : ($order->trip_id ? 'orders.collecting_help' : 'orders.edit_help')) }}</span>
                @if ($order->status === 'new')
                    <button form="order" name="confirm" value="1" class="btn">{{ t('orders.confirm') }}</button>
                @else
                    <button form="order" data-needs-change disabled class="btn">{{ t('orders.save_changes') }}</button>
                @endif
            </x-footer>
        </x-slot:footer>
        <x-slot:dialogs>
            <x-dialog id="cancel" :title="t('orders.cancel_ask')" :action="route('orders.cancel', $order->id)" :save="t('orders.cancel_yes')" danger><p>{{ t('orders.cancel_help') }}</p></x-dialog>
            <x-dialog id="slot" :title="t('orders.change_slot')" :action="route('orders.slot', $order->id)">
                <x-field name="slot" :label="t('add_order.when')">@foreach ($slots as $slot)<option value="{{ $slot['key'] }}">{{ $slot['label'] }}</option>@endforeach</x-field>
            </x-dialog>
            <script type="application/json" id="order-config">@json($config)</script>
        </x-slot:dialogs>
    @endif
</x-panel>
