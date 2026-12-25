@props(['name', 'unit', 'photo' => null, 'size' => 'size-9'])
<span class="flex min-w-0 items-center gap-2.5">
    @if ($photo)<img src="{{ $photo }}" alt="" loading="lazy" class="{{ $size }} flex-none rounded-md object-cover">@else<span class="{{ $size }} flex flex-none items-center justify-center rounded-md bg-pale text-slate"><x-icon name="box" /></span>@endif
    <span><b>{{ $name }}</b> <span class="text-[14px] text-slate">{{ $unit }}</span></span>
</span>
