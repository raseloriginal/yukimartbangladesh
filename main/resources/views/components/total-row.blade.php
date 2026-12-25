@props(['label', 'live' => null])
<div class="flex border-t border-line first:border-t-0">
    <span class="flex flex-1 items-center px-4 py-2.5">{{ $label }}</span>
    <span class="w-[148px] flex-none border-l border-line px-4 py-2.5 text-right text-[17px] font-semibold" @if ($live) data-total="{{ $live }}" @endif>{{ $slot }}</span>
</div>
