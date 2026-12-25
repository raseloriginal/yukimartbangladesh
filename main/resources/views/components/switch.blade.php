@props(['name' => 'active', 'label'])
<label {{ $attributes->class('flex min-h-12 items-center gap-3') }}>
    <input type="checkbox" name="{{ $name }}" value="1" class="size-6 flex-none accent-pond"><span class="font-semibold">{{ $label }}</span>
</label>
