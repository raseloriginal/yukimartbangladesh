@props(['title', 'icon' => 'alert', 'tone' => 'warn'])
<div {{ $attributes->class(['flex gap-3 rounded-box border px-4 py-3', 'border-marigold bg-marigold-light' => $tone === 'warn', 'border-green bg-white' => $tone === 'good']) }}>
    <x-icon :name="$icon" @class(['mt-0.5', 'text-green' => $tone === 'good']) />
    <div class="min-w-0"><b>{{ $title }}</b>{{ $slot }}</div>
</div>
