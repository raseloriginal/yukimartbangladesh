@props(['name', 'label', 'type' => 'text', 'money' => false])
<label class="flex flex-col gap-1">
    <span class="label">{{ $label }}</span>
    @if ($slot->isEmpty())
        <input name="{{ $name }}" type="{{ $type }}" @if ($money) inputmode="numeric" @endif autocomplete="off" {{ $attributes->class(['input', 'input-money' => $money]) }}>
    @else
        <select name="{{ $name }}" {{ $attributes->class('input') }}>{{ $slot }}</select>
    @endif
    <x-error :for="$name" />
</label>
