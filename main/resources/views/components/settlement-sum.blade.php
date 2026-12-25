{{-- What must be handed in, line by line. The other expense is updated by trip.js while he types. --}}
@props(['totals', 'cash' => null, 'live' => false])
@php
    $lines = [
        [t('sum.opening'), $totals->opening, []],
        [t('sum.collection'), $totals->collection, [[t('sum.delivered'), $totals->delivered], [t('sum.new_due'), $totals->newDue], [t('sum.old_due'), $totals->oldDue]]],
        [t('sum.expenses'), $totals->expenses, [[t('sum.outside'), $totals->outside], [$totals->otherNote ? t('sum.other', ['why' => $totals->otherNote]) : t('sum.other_empty'), $totals->otherExpense]]],
    ];
@endphp
<div class="card">
    @foreach ($lines as $i => [$label, $amount, $parts])
        <div class="border-t border-line first:border-t-0">
            <div class="flex items-baseline justify-between gap-3 px-4 pt-2.5 pb-2 text-[17px] font-semibold"><span>{{ $label }}</span><span @if ($live && $i === 2) data-sum-expenses @endif>{{ taka($amount) }}</span></div>
            @if ($parts)
                <dl class="mx-4 mb-2.5 flex flex-col gap-1 border-l-2 border-line pl-3 text-slate">
                    @foreach ($parts as $j => [$name, $part])
                        <div class="flex justify-between gap-3"><dt class="min-w-0 break-words" @if ($live && $i === 2 && $j === 1) data-sum-why @endif>{{ $name }}</dt><dd @if ($live && $i === 2 && $j === 1) data-sum-other @endif>{{ taka($part) }}</dd></div>
                    @endforeach
                </dl>
            @endif
        </div>
    @endforeach
    <div class="flex items-baseline justify-between gap-3 border-t-4 border-double border-ink px-4 py-2 font-bold"><span class="text-[18px]">{{ t('sum.payable') }}</span><span class="text-[26px] leading-tight" @if ($live) data-sum-payable @endif>{{ taka($totals->payable) }}</span></div>
    @if ($cash !== null)<div class="flex items-baseline justify-between gap-3 border-t border-line px-4 py-2.5 text-[17px] font-semibold"><span>{{ t('sum.cash') }}</span><span>{{ taka($cash) }}</span></div>@endif
    {{ $slot }}
</div>
