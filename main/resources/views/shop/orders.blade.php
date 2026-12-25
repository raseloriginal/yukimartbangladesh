<x-trip-page :title="t('shop.all_orders')" :help="t('shop.orders_of', ['phone' => phone_label($phone), 'n' => $count])" :back="route('shop.find')" entry="shop">
    @forelse ($groups as $name => $orders)
        <section class="flex flex-col gap-3"><h2 class="text-[20px]">{{ t('shop.'.$name) }}</h2>
            @foreach ($orders as $order)
                <a href="{{ route('shop.order', ['number' => $order->number]) }}" class="flex items-center gap-3 rounded-box border border-line bg-white p-3">
                    <x-photo :src="App\Models\Product::photoLink($order->items[0]->photo)" />
                    <span class="flex min-w-0 flex-1 flex-col items-start gap-0.5"><b>{{ $name === 'now' || ! $order->date ? card_time($order) : day_label($order->date) }}</b>
                        <span class="text-[14px] text-slate">{{ t('shop.order', ['n' => $order->number]) }}. {{ collect($order->items)->map(fn ($i) => $i->name.' '.t('count', ['n' => $i->quantity]))->join(', ') }}</span><x-status :status="$order->status" /></span>
                    <b class="text-[20px]">{{ taka($order->total) }}</b><x-icon name="next" class="text-slate" />
                </a>
            @endforeach
        </section>
    @empty
        <x-empty :title="t('shop.no_orders')" :help="t('shop.no_orders_help')"><a href="{{ route('shop.find') }}" class="btn btn-2">{{ t('shop.other_number') }}</a></x-empty>
    @endforelse
</x-trip-page>
