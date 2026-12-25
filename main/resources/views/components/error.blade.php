{{-- Filled by forms.js. for="" shows a message about the whole form. --}}
@props(['for' => ''])
<div data-error="{{ $for }}" role="alert" hidden {{ $attributes->class('flex gap-2 font-semibold text-red') }}><x-icon name="alert" class="mt-0.5" /><span data-message></span></div>
