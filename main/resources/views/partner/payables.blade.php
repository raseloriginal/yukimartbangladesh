@php($zero = (object) ['old' => 0, 'today' => 0, 'total' => 0])
<x-panel :title="t('payables.title')" :help="t('payables.help')" section="money" page="payables" :back="$listOnly ? null : route('payables')">
    <main class="grid content-start gap-5 p-4 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)] lg:gap-8 lg:px-8 lg:py-4">
        @if (! $chosen)
            <div class="lg:col-span-2"><x-empty :title="t('suppliers.empty')" :help="t('suppliers.empty_help')" /></div>
        @else
            <div @class(['card self-start max-lg:-mx-4 max-lg:rounded-none max-lg:border-x-0', 'max-lg:hidden' => ! $listOnly])>
                <table class="table stack">
                    <thead><tr><th>{{ t('payables.supplier') }}</th>@foreach (['old', 'today', 'total'] as $head)<th class="num">{{ t('payables.'.$head) }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach ($suppliers as $supplier)
                            @php($owed = $payables[$supplier->id] ?? $zero)
                            <tr @class(['relative', 'lg:bg-pond-light' => $supplier->id === $chosen->id])>
                                <td class="py-1.5!"><div><a href="{{ route('payables.show', $supplier->id) }}" class="text-[17px] font-bold after:absolute after:inset-0">{{ $supplier->name }}</a><div class="text-[14px]">{{ $today[$supplier->id] ?? '' }}</div></div></td>
                                <td class="num" data-label="{{ t('payables.old') }}">{{ taka($owed->old) }}</td><td class="num" data-label="{{ t('payables.today') }}">{{ taka($owed->today) }}</td><td class="num text-[18px] font-bold" data-label="{{ t('payables.total') }}">{{ taka($owed->total) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="font-bold"><tr class="border-t-4! border-double border-ink!"><td class="py-2!">{{ t('payables.sum') }}</td>@foreach (['old', 'today', 'total'] as $part)<td class="num {{ $part === 'total' ? 'text-[22px]' : '' }}" data-label="{{ t('payables.'.$part) }}">{{ taka(collect($payables)->sum($part)) }}</td>@endforeach</tr></tfoot>
                </table>
            </div>
            @php($owed = $payables[$chosen->id] ?? $zero)
            <div @class(['flex min-w-0 flex-col gap-4', 'max-lg:hidden' => $listOnly])>
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div><h2 class="text-[22px]">{{ $chosen->name }}</h2><p class="text-slate">{{ phone_label($chosen->phone) }}</p></div>
                    <div class="flex gap-3"><a href="tel:{{ $chosen->phone }}" aria-label="{{ t('call') }}" class="btn btn-2 btn-icon"><x-icon name="phone" size="22" /></a>@if ($owed->total > 0)<button type="button" data-open="pay" class="btn">{{ t('payables.pay') }}</button>@endif</div>
                </div>
                <div @class(['flex items-center justify-between rounded-box border px-4 py-2.5', $owed->old > 0 ? 'border-marigold bg-marigold-light' : 'border-line bg-white'])><b>{{ t($owed->total < 0 ? 'payables.advance' : 'payables.to_pay_today') }}</b><b class="text-[28px]">{{ taka($owed->total < 0 ? -$owed->total : $owed->old) }}</b></div>
                <h2>{{ t('payables.history') }}</h2>
                @if ($history->isEmpty())<p class="card px-4 py-3">{{ t('payables.no_history') }}</p>@else
                    <div class="card">
                        <table class="table stack">
                            <thead><tr><th>{{ t('payables.when') }}</th><th>{{ t('payables.what') }}</th>@foreach (['taken', 'paid_col', 'balance'] as $head)<th class="num">{{ t('payables.'.$head) }}</th>@endforeach</tr></thead>
                            <tbody>
                                @foreach ($history as $row)
                                    <tr><td class="whitespace-nowrap max-lg:font-bold">{{ day_label($row->date, false) }}</td>
                                        <td class="max-lg:text-left!"><div><b>{{ t('payables.kinds.'.$row->kind) }}</b>@if ($row->goods || $row->note)<span class="block text-[14px]">{{ $row->goods ?: $row->note }}</span>@endif</div></td>
                                        <td class="num" data-label="{{ t('payables.taken') }}">{{ $row->kind === 'paid' ? '' : taka($row->amount) }}</td><td class="num" data-label="{{ t('payables.paid_col') }}">{{ $row->kind === 'paid' ? taka(-$row->amount) : '' }}</td><td class="num font-bold" data-label="{{ t('payables.balance') }}">{{ taka($row->balance) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endif
    </main>
    @if ($chosen && $owed->total > 0)
        <x-slot:dialogs>
            <x-amount-dialog id="pay" :title="t('payables.pay_to', ['name' => $chosen->name])" :action="route('payables.pay', $chosen->id)" :max="$owed->total" dated :note="t('payables.note')" :question="t('payables.how_much')"
                :label="t('payables.total')" :over="t('errors.over_payable', ['due' => taka($owed->total)])" :left="t('payables.left')" :save="t('payables.save')" done="gave"
                :quick="($owed->old > 0 && $owed->today > 0 ? [t('payables.pay_old', ['amount' => taka($owed->old)]) => $owed->old] : []) + [t('payables.pay_all', ['amount' => taka($owed->total)]) => $owed->total]">
                <div class="card"><x-total-row :label="t('payables.old')">{{ taka($owed->old) }}</x-total-row><x-total-row :label="t('payables.plus_today')">{{ taka($owed->today) }}</x-total-row>
                    <div class="flex border-t-4 border-double border-ink"><b class="flex flex-1 items-center px-4 text-[18px]">{{ t('payables.total') }}</b><b class="w-[148px] border-l border-line px-4 py-1 text-right text-[26px]">{{ taka($owed->total) }}</b></div></div>
            </x-amount-dialog>
        </x-slot:dialogs>
    @endif
</x-panel>
