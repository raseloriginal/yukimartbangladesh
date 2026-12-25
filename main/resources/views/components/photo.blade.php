@props(['product', 'size' => 'size-14'])
@if ($product->photoUrl())<img src="{{ $product->photoUrl() }}" alt="" class="{{ $size }} flex-none rounded-md bg-white object-cover">@else<span class="{{ $size }} flex flex-none items-center justify-center rounded-md bg-pale text-slate"><x-icon name="box" /></span>@endif
