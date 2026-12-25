@props(['total' => null, 'live' => false])
<div class="card">
    {{ $slot }}
    <div class="flex border-t-4 border-double border-ink">
        <b class="flex flex-1 items-center px-4 py-2.5 text-[18px]">{{ t('orders.total') }}</b>
        <b class="w-[148px] flex-none border-l border-line px-4 py-1.5 text-right text-[28px]" @if ($live) data-total="total" @endif>{{ $total }}</b>
    </div>
</div>
