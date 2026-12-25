@props(['name', 'label', 'value' => ''])
<label class="flex flex-col gap-1.5">
    <span class="text-[17px] font-bold">{{ $label }}</span>
    <span class="flex h-14 items-center rounded-box border-2 border-ink bg-white px-4 text-[24px] font-bold focus-within:outline-3 focus-within:outline-offset-2 focus-within:outline-marigold">৳<input name="{{ $name }}" value="{{ $value }}" inputmode="numeric" autocomplete="off" {{ $attributes->class('h-full min-w-0 flex-1 text-right outline-none') }}></span>
    <x-error :for="$name" />
</label>
