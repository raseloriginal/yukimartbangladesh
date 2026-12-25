{{-- Money received or paid: a full amount in one tap or any amount up to the limit. amount.js shows what is left. --}}
@props(['id', 'title', 'action', 'max', 'label', 'over', 'left', 'save', 'done', 'quick' => null, 'dated' => false, 'note' => null, 'question' => null])
<x-dialog :$id :$title>
    <form data-ajax data-amount data-max="{{ $max }}" data-done="{{ $done }}" data-over="{{ $over }}" method="post" action="{{ $action }}" class="flex flex-col gap-4" novalidate>
        {{ $slot }}
        @if ($slot->isEmpty())
            <div class="card flex"><span class="flex flex-1 items-center px-4 font-semibold">{{ $label }}</span><b class="border-l border-line px-4 py-1.5 text-[28px] leading-tight">{{ taka($max) }}</b></div>
        @endif
        <div class="flex gap-3">
            @foreach ($quick ?? [t('dues.full', ['due' => taka($max)]) => $max] as $text => $amount)
                <button type="button" data-quick="{{ $amount }}" class="btn btn-2 flex-1">{{ $text }}</button>
            @endforeach
        </div>
        <x-big-money name="amount" :label="$question ?? t('dues.or_type')" />
        @if ($dated)
            <div class="grid grid-cols-2 gap-3">
                <x-field name="date" type="date" :label="t('dues.date')" :value="now()->toDateString()" :max="now()->toDateString()" />
                <x-field name="note" :label="$note ?? t('dues.note')" maxlength="300" />
            </div>
        @endif
        <div class="flex justify-between font-semibold"><span>{{ $left }}</span><b data-left>{{ taka($max) }}</b></div>
        <x-error />
        <button data-go data-label="{{ $save }}" class="btn min-h-14 text-[18px]">{{ $save }}</button>
    </form>
</x-dialog>
