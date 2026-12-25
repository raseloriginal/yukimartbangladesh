@props(['title', 'help' => null])
<div class="card flex flex-col items-center gap-3 px-6 py-12 text-center">
    <h2>{{ $title }}</h2>
    @if ($help)<p class="max-w-md">{{ $help }}</p>@endif
    {{ $slot }}
</div>
