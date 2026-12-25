@php($rows = [
    t('shop.number') => $order->number,
    t('shop.time') => card_time($order),
    t('shop.address') => "$order->address, $order->area",
    t('shop.items') => collect($order->items)->map(fn ($i) => "$i->name $i->unit, ".t('count', ['n' => $i->quantity])),
])
<x-base :title="t('shop.placed')" entry="shop">
<div class="mx-auto flex min-h-dvh max-w-[560px] flex-col lg:border-x lg:border-line">
    <main class="flex flex-1 flex-col gap-5 px-4 pt-10 pb-4">
        <div class="flex flex-col items-center gap-2 text-center"><span class="flex size-19 items-center justify-center rounded-full bg-pond text-white"><x-icon name="check" size="48" width="3" /></span><h1 class="text-[26px]">{{ t('shop.placed') }}</h1></div>
        @if (session('already'))<x-notice :title="t('shop.already')"><p>{{ t($order->shop_phone ? 'shop.already_help' : 'shop.already_wait', ['phone' => phone_label((string) $order->shop_phone)]) }}</p></x-notice>@endif
        <x-notice :title="t('shop.will_call')" icon="phone"><p>{{ t($order->shop_phone ? 'shop.will_call_help' : 'shop.will_call_wait', ['phone' => phone_label($order->phone)]) }}</p></x-notice>
        <dl class="card rows">
            @foreach ($rows as $label => $value)
                <div class="flex gap-3 px-4 py-2.5"><dt class="w-[104px] flex-none text-slate">{{ $label }}</dt><dd class="min-w-0 flex-1 font-semibold break-words">@foreach (collect($value) as $line)<div>{{ $line }}</div>@endforeach</dd></div>
            @endforeach
            <div class="flex items-center justify-between gap-3 px-4 py-2 font-bold"><dt class="text-[18px]">{{ t($order->shop_phone ? 'shop.to_pay' : 'shop.goods_about') }}</dt><dd class="text-[32px]">{{ taka($order->total) }}</dd></div>
        </dl>
    </main>
    <footer class="sticky bottom-0 flex flex-col gap-2.5 border-t border-line bg-white px-4 pt-3 pb-4">
        <a href="{{ route('shop.order', ['number' => $order->number]) }}" class="btn min-h-13 text-[18px]">{{ t('shop.track') }}</a>
        <a href="{{ route('shop') }}" class="btn btn-2">{{ t('shop.back_home') }}</a>
    </footer>
</div>
</x-base>
