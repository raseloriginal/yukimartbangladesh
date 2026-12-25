<x-trip-page :title="t('door.why')" :help="$order->name.', '.t('orders.number', ['n' => $order->number]).', '.taka($order->total)" :back="route('trip.order', [$trip->id, $order->id])">
    <form id="cancel" data-ajax method="post" action="{{ route('trip.cancel', [$trip->id, $order->id]) }}" class="flex flex-col gap-3" novalidate>
        @foreach (App\Services\DeliveryService::CANCEL_REASONS as $reason)
            <label class="flex min-h-14 items-center gap-3 rounded-box border border-slate bg-white px-4 text-[18px] has-checked:border-2 has-checked:border-pond has-checked:font-bold"><input type="radio" name="reason" value="{{ $reason }}" class="size-6 accent-pond">{{ t("door.reasons.$reason") }}</label>
        @endforeach
        <x-error for="reason" /><x-error />
        <p>{{ t('door.cancel_help', ['goods' => $order->itemsLabel()]) }}</p>
    </form>
    <x-slot:footer><button form="cancel" class="btn min-h-14 bg-red text-[18px]"><x-icon name="close" />{{ t('door.cancel') }}</button></x-slot:footer>
</x-trip-page>
