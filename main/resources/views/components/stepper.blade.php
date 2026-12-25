{{-- A whole number with - and +. trip.js keeps it between min and max. --}}
@props(['name', 'value', 'max', 'min' => 0, 'label'])
<span data-stepper data-min="{{ $min }}" data-max="{{ $max }}" class="flex h-14 w-44 flex-none items-center rounded-box bg-pond text-white">
    <button type="button" data-by="-1" aria-label="{{ t('fewer') }}" class="flex h-14 w-14 flex-none items-center justify-center"><x-icon name="minus" size="26" width="3" /></button>
    <input name="{{ $name }}" value="{{ $value }}" inputmode="numeric" autocomplete="off" aria-label="{{ $label }}" {{ $attributes->class('h-full w-full min-w-0 flex-1 text-center text-[24px] font-bold') }}>
    <button type="button" data-by="1" aria-label="{{ t('more') }}" class="flex h-14 w-14 flex-none items-center justify-center"><x-icon name="plus" size="26" width="3" /></button>
</span>
