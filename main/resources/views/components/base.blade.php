{{-- live: load the page again when the realtime service says something changed. --}}
{{-- entry: app = the panels, shop = the customer website. --}}
@props(['title', 'live' => false, 'entry' => 'app'])
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0F4C5C">
    @if ($live)<meta name="live" content="{{ App\Services\Live::pass() }}" data-url="{{ config('app.realtime.url') }}">@endif
    <title>{{ $title }} – {{ t('app') }}</title>
    @vite(['resources/css/app.css', "resources/js/$entry.js"])
</head>
<body>
{{ $slot }}
<script type="application/json" id="texts">@json($entry === 'shop' ? [...t('js'), ...t('shop.js')] : t('js'))</script>
</body>
</html>
