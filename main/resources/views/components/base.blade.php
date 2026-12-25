@props(['title'])
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0F4C5C">
    <title>{{ $title }} – {{ t('app') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
{{ $slot }}
<script type="application/json" id="texts">@json(t('js'))</script>
</body>
</html>
