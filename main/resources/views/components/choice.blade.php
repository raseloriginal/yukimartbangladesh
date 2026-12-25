{{-- One answer out of a few, big enough for a thumb. --}}
@props(['name', 'value', 'label'])
<label class="flex min-h-13 items-center gap-2.5 rounded-box border-2 border-line bg-white px-3.5 py-1.5 font-semibold has-checked:border-pond">
    <input type="radio" name="{{ $name }}" value="{{ $value }}" {{ $attributes->class('size-5.5 flex-none accent-pond') }}><span>{{ $label }}</span>
</label>
