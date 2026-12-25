{{-- D8: full payment in one tap, or what the customer gave. door.js shows what stays due. --}}
@props(['order', 'trip', 'ask', 'paid' => null])
<x-dialog id="pay" :title="t('door.how_much', ['name' => $order->name])">
    <form id="pay-form" data-ajax data-pay data-ask="{{ $ask->order }}" data-old="{{ $ask->old }}" method="post" action="{{ $paid === null ? route('trip.order', [$trip->id, $order->id]) : route('trip.payment', [$trip->id, $order->id]) }}" class="flex flex-col gap-3.5" novalidate>
        <input type="hidden" name="seen_total" value="{{ $ask->total }}">
        <div data-hidden-taken></div>
        <div class="card">
            <x-total-row :label="t('door.this_order')"><span data-pay-order>{{ taka($ask->order) }}</span></x-total-row>
            <x-total-row :label="t('door.old_due')">{{ taka($ask->old) }}</x-total-row>
            <div class="flex border-t-4 border-double border-ink"><b class="flex flex-1 items-center px-4 text-[18px]">{{ t('door.total') }}</b><b data-pay-total class="w-[148px] border-l border-line px-4 py-1.5 text-right text-[28px]">{{ taka($ask->total) }}</b></div>
        </div>
        <button type="button" data-full class="btn btn-2 min-h-14 text-[18px]">{{ t('door.full', ['total' => taka($ask->total)]) }}</button>
        <x-big-money name="paid" :label="t('door.or_type')" :value="$paid === null ? '' : intdiv($paid, 100)" />
        <div data-due hidden class="flex min-h-16 items-center justify-between rounded-box border border-marigold bg-marigold-light px-4 py-1.5"><span><b>{{ t('door.due_left') }}</b><span class="flex items-center gap-1.5 text-[14px]"><x-icon name="half" size="18" /><span data-due-word></span></span></span><b data-due-amount class="text-[26px]"></b></div>
        <div data-paid-full hidden class="flex min-h-16 items-center gap-2 rounded-box border border-green bg-white px-4 text-[18px] font-bold text-green"><x-icon name="check-circle" />{{ t('door.paid') }}</div>
        <x-error />
        <button data-finish disabled class="btn min-h-14 text-[18px]">{{ t('door.finish', ['amount' => '৳…']) }}</button>
    </form>
</x-dialog>
