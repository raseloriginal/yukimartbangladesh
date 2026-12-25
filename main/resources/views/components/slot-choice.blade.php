@props(['slots'])
@if ($slots->isEmpty())
    <p class="card px-4 py-3.5">{{ t('add_order.no_slots') }}</p>
@else
    @php($first = $slots->first()['key'])
    <input type="hidden" name="slot" value="{{ $first }}">
    <div class="hidden flex-col gap-2 lg:flex">
        @foreach ($slots as $slot)
            <label class="flex min-h-12 items-center gap-2.5 rounded-box border-2 border-line bg-white px-3.5 font-semibold has-checked:border-pond">
                <input type="radio" data-slot name="slot_choice" value="{{ $slot['key'] }}" @checked($slot['key'] === $first) class="size-5.5 accent-pond">{{ $slot['label'] }}
            </label>
        @endforeach
    </div>
    <label class="flex flex-col gap-1 lg:hidden">
        <span class="label">{{ t('add_order.when') }}</span>
        <select data-slot class="input">@foreach ($slots as $slot)<option value="{{ $slot['key'] }}">{{ $slot['label'] }}</option>@endforeach</select>
    </label>
@endif
<x-error for="slot" />
