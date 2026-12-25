{{-- live: load the page again when the realtime service says something changed. --}}
{{-- entry: app = the panels, shop = the customer website. --}}
@props(['title', 'live' => false, 'entry' => 'app'])
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <style>@media (prefers-reduced-motion: no-preference) { @view-transition { navigation: auto; } }</style>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0F4C5C">
    @if ($live)<meta name="live" content="{{ App\Services\Live::pass() }}" data-url="{{ config('app.realtime.url') }}">@endif
    <link rel="manifest" href="{{ panel() ? route('manifest.panel', panel()) : route('manifest') }}">
    <link rel="icon" href="/favicon.ico" sizes="32x32">
    <link rel="icon" type="image/svg+xml" href="/images/app/favicon.svg">
    <link rel="apple-touch-icon" href="/images/app/icon-180.png">
    <meta property="og:image" content="{{ url('/images/app/share.png') }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="worker" content="{{ worker_url() }}">
    <title>{{ $title }} – {{ t('app') }}</title>
    {{-- The next page starts to load when a finger touches its link, not when the finger lifts. --}}
    <script type="speculationrules">{"prefetch":[{"where":{"and":[{"href_matches":"/*"},{"not":{"selector_matches":"[target]"}}]},"eagerness":"conservative"}]}</script>
    @vite(['resources/css/app.css', "resources/js/$entry.js"])
</head>
<body>
{{ $slot }}
<script type="application/json" id="texts">@json($entry === 'shop' ? [...t('js'), ...t('shop.js')] : t('js'))</script>
</body>
</html>
