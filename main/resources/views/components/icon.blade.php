@props(['name', 'size' => 20, 'width' => 2])
@php
    $shapes = [
        'check-circle' => '<circle cx="12" cy="12" r="9"/><path d="M8 12.5l3 3 5-6"/>',
        'phone' => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/>',
        'alert' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v6M12 16.5v.1"/>',
        'back' => '<path d="M20 12H5M11 5l-7 7 7 7"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'minus' => '<path d="M5 12h14"/>',
        'cash' => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="3"/>',
        'list' => '<path d="M8 6h12M8 12h12M8 18h12M4 6v.1M4 12v.1M4 18v.1"/>',
        'tag' => '<path d="M3 12V4h8l10 10-8 8zM7.5 8.5v.1"/>',
        'truck' => '<path d="M2 6h12v10H2zM14 10h4l4 3v3h-8"/><circle cx="7" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
        'gear' => '<circle cx="12" cy="12" r="3"/><path d="M12 3v3M12 18v3M3 12h3M18 12h3M5.6 5.6l2.1 2.1M16.3 16.3l2.1 2.1M5.6 18.4l2.1-2.1M16.3 7.7l2.1-2.1"/>',
        'check' => '<path d="M5 13l4 4L19 7"/>',
        'close' => '<path d="M6 6l12 12M18 6L6 18"/>',
        'arrow' => '<path d="M12 3l7 17-7-4-7 4z"/>',
        'bell' => '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4zM10 21h4"/>',
        'half' => '<circle cx="12" cy="12" r="9"/><path d="M12 3a9 9 0 0 1 0 18z" fill="currentColor"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/>',
        'locate' => '<circle cx="12" cy="12" r="6"/><path d="M12 2v4M12 18v4M2 12h4M18 12h4"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'eye' => '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12"/><circle cx="12" cy="12" r="3"/>',
        'down' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v9M8 12.5l4 4 4-4"/>',
        'up' => '<circle cx="12" cy="12" r="9"/><path d="M12 17V8M8 11.5l4-4 4 4"/>',
        'lock' => '<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
        'next' => '<path d="M9 5l7 7-7 7"/>',
        'bag' => '<path d="M5 8h14l-1 13H6zM8.5 8V6.5a3.5 3.5 0 0 1 7 0V8"/>',
        'box' => '<path d="M4 8l8-4 8 4v8l-8 4-8-4zM4 8l8 4 8-4M12 12v8"/>',
    ];
@endphp
<svg aria-hidden="true" width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="{{ $width }}" stroke-linecap="round" stroke-linejoin="round" {{ $attributes->class('flex-none') }}>{!! $shapes[$name] !!}</svg>
