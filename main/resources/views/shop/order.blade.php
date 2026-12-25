@php
    $steps = ['new', 'confirmed', 'dispatched', 'out_for_delivery', 'delivered'];
    $at = in_array($order->status, ['delivered', 'partially_delivered', 'cancelled'], true) ? null : array_search($order->status, $steps, true);
@endphp
<x-trip-page :title="t('shop.order', ['n' => $order->number])" :help="card_time($order)" :back="route($listed ? 'shop.orders' : 'shop.find')" entry="shop">
    <section class="flex flex-col gap-3"><h2 class="text-[20px]">{{ t('shop.where_now') }}</h2>
        @if ($at === null)<div><x-status :status="$order->status" /></div>@else
        <ol class="flex flex-col">
            @foreach ($steps as $i => $step)
                <li class="flex gap-3" @if ($i === $at) aria-current="step" @endif>
                    <span class="flex flex-col items-center">
                        <span @class(['flex size-7 flex-none items-center justify-center rounded-full', 'bg-pond text-white' => $i <= $at, 'border-2 border-slate bg-white' => $i > $at])>@if ($i <= $at)<x-icon name="check" size="16" width="3" />@endif</span>
                        @unless ($loop->last)<span @class(['min-h-3.5 w-1 flex-1', 'bg-pond' => $i < $at, 'bg-line' => $i >= $at])></span>@endunless
                    </span>
                    <span class="flex flex-1 items-baseline justify-between gap-2 pt-0.5 pb-2.5"><span @class(['font-semibold' => $i < $at, 'text-[20px] font-bold' => $i === $at, 'text-slate' => $i > $at])>{{ t('status.'.$step) }}</span>@if ($i <= $at)<span class="text-[14px] text-slate">{{ t($i === $at ? 'shop.step_now' : 'shop.step_done') }}</span>@endif</span>
                </li>
            @endforeach
        </ol>@endif
    </section>
    <section class="flex flex-col gap-3"><h2 class="text-[20px]">{{ t('shop.what') }}</h2>
        <x-totals :total="taka($order->total)">
            @foreach ($order->items as $item)<x-total-row :label="$item->name.' '.$item->unit.', '.t('count', ['n' => $item->quantity])">{{ taka($item->price * $item->quantity) }}</x-total-row>@endforeach
            @if ($order->discount)<x-total-row :label="t('shop.coupon_row')">{{ taka($order->discount) }}</x-total-row>@endif
            <x-total-row :label="t('shop.delivery')">{{ $order->delivery_cost === null ? t('shop.by_phone') : ($order->delivery_cost ? taka($order->delivery_cost) : t('orders.free')) }}</x-total-row>
        </x-totals>
    </section>
    @if ($order->shop_phone)<a href="tel:{{ $order->shop_phone }}" class="btn btn-2"><x-icon name="phone" size="24" />{{ t('shop.call_shop') }}</a>@endif
</x-trip-page>
