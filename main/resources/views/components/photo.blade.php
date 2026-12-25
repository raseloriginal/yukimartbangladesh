@props(['product' => null, 'src' => null, 'size' => 'size-14'])
@php($src ??= $product?->photoUrl())
@if ($src)<img src="{{ $src }}" alt="" class="{{ $size }} flex-none rounded-md bg-white object-cover">@else<span class="{{ $size }} flex flex-none items-center justify-center rounded-md bg-pale text-slate"><x-icon name="box" /></span>@endif
