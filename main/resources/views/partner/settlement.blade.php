@php
    $s = $trip->settlement;
    $waiting = $trip->stage === 'submitted';
    $name = $trip->man->name;
    $sent = $trip->settlementEvents->where('event', 'submitted')->last();
    $over = $extra->sum('amount');
    $note = match (true) { $s->difference > 0 => t($waiting ? 'review.on_his_name' : 'review.was_on_his_name', ['name' => $name]), $s->difference < 0 => t('review.over_help'), default => null };
    $sums = ['ordered' => taka($totals->ordered), 'lost' => taka($totals->lostDiscount), 'delivered' => taka($totals->delivered), 'returned' => taka($totals->returned), 'out' => taka($totals->outForDelivery)];
@endphp
<x-panel :title="t($waiting ? 'review.title' : 'review.closed_title', ['name' => $name])" section="delivery" page="trips" :back="route('trips')" :live="$waiting"
         :help="$trip->label().'। '.t('review.sent_at', ['time' => day_label($sent->created_at).' '.clock_part($sent->created_at)])">
    <x-slot:action>@if ($waiting)<x-chip tone="new" icon="alert">{{ t('review.to_check') }}</x-chip>@else<x-chip tone="good" icon="check-circle">{{ t('review.confirmed_chip') }}</x-chip>@endif</x-slot:action>
    <main class="grid content-start gap-6 p-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)] lg:gap-8 lg:px-8 lg:py-4">
        <div class="flex flex-col gap-5">
            <x-settlement-sum :$totals :cash="$s->cash_in_hand"><x-result box :difference="$s->difference" :$note class="rounded-none!" /></x-settlement-sum>
            <section class="flex flex-col gap-2">
                <h2>{{ t('review.cash_by') }}</h2>
                <div class="card rows">
                    @foreach ($cash as $entry)
                        <div class="flex items-center justify-between gap-3 px-4 py-2"><span>{{ t($entry->kind === 'opening' ? 'sum.opening' : 'sum.added') }}<span class="block text-[14px] text-slate">{{ t('sum.by', ['name' => $entry->name, 'role' => t('sum.roles.'.$entry->user_role)]) }}, {{ day_label($entry->created_at) }} {{ clock_part(Illuminate\Support\Carbon::parse($entry->created_at)) }}</span></span><b>{{ taka($entry->amount) }}</b></div>
                    @endforeach
                </div>
            </section>
            @if ($trip->settlementEvents->count() > 1)
                <section class="flex flex-col gap-2">
                    <h2>{{ t('review.history') }}</h2>
                    <div class="card rows">
                        @foreach ($trip->settlementEvents as $event)<div class="px-4 py-2"><span class="flex justify-between gap-3"><b>{{ t('review.events.'.$event->event) }}</b><span class="text-slate">{{ day_label($event->created_at) }} {{ clock_part($event->created_at) }}</span></span>@if ($event->note)<p>{{ $event->note }}</p>@endif</div>@endforeach
                    </div>
                </section>
            @endif
        </div>
        <div class="flex min-w-0 flex-col gap-5">
            <section class="flex flex-col gap-2">
                <h2>{{ t('review.by_order') }}</h2>
                <div class="card">
                    <table class="table stack">
                        <thead><tr><th>{{ t('review.customer') }}</th>@foreach (['order', 'old_due', 'paid', 'new_due'] as $head)<th class="num">{{ t('review.'.$head) }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach ($orders as $order)
                                @php($pay = $payments[$order->id] ?? null)
                                <tr class="relative">
                                    <td class="py-1.5!"><div><a href="{{ route('orders.show', $order->id) }}" class="font-bold after:absolute after:inset-0">{{ $order->name }}</a>
                                        @if ($order->status === 'partially_delivered')<div class="text-[14px]">{{ t('status.partially_delivered') }}, {{ t('review.less_from', ['from' => taka($order->total)]) }}@if ($order->discount), {{ t('review.lost') }} {{ taka($order->discount) }}@endif</div>@endif</div></td>
                                    <td class="num" data-label="{{ t('review.order') }}">{{ taka($order->final_total ?? $order->total) }}</td>
                                    <td class="num" data-label="{{ t('review.old_due') }}">{{ taka((int) $pay?->for_old_due) }}</td>
                                    <td class="num font-bold" data-label="{{ t('review.paid') }}">@if ($order->status === 'cancelled')<x-status status="cancelled" />@else{{ taka((int) $pay?->amount) }}@endif</td>
                                    <td class="num" data-label="{{ t('review.new_due') }}">{{ taka($order->isDelivered() ? $order->final_total - $pay->for_order : 0) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="font-bold"><tr class="border-t-4! border-double border-ink!"><td class="py-2!">{{ t('review.total') }}</td>
                            @foreach (['order' => $totals->delivered, 'old_due' => $totals->oldDue, 'paid' => $totals->collection, 'new_due' => $totals->newDue] as $head => $amount)<td class="num" data-label="{{ t('review.'.$head) }}">{{ taka($amount) }}</td>@endforeach</tr></tfoot>
                    </table>
                </div>
                <p class="text-slate">{{ t($totals->lostDiscount ? 'review.check_sum_coupon' : 'review.check_sum', $sums) }}</p>
            </section>
            <div class="grid gap-5 lg:grid-cols-2">
                <section class="flex flex-col gap-2">
                    <h2>{{ t('review.outside') }}</h2>
                    <div class="card rows">
                        @forelse ($outside as $row)<div class="flex justify-between gap-3 px-4 py-2"><span><b>{{ $row->name }}</b> {{ $row->unit }}<span class="block text-[14px]">{{ $row->paid % $row->quantity ? t('review.pieces', ['n' => $row->quantity]) : t('review.each', ['n' => $row->quantity, 'price' => taka(intdiv($row->paid, $row->quantity))]) }}</span></span><b>{{ taka($row->paid) }}</b></div>
                        @empty<p class="px-4 py-2.5">{{ t('review.nothing') }}</p>@endforelse
                    </div>
                </section>
                <section class="flex flex-col gap-2">
                    <h2>{{ t('review.returns') }}</h2>
                    <div class="card rows">
                        @forelse ($returns as $row)<div class="flex justify-between gap-3 px-4 py-2"><span><b>{{ $row->place ?? t('review.kept') }}</b><span class="block text-[14px]">{{ $row->name }} {{ $row->unit }}@if ($row->outside), {{ t('review.from_outside') }}@endif</span></span><b>{{ t('count', ['n' => $row->quantity]) }}</b></div>
                        @empty<p class="px-4 py-2.5">{{ t('review.nothing') }}</p>@endforelse
                    </div>
                </section>
            </div>
            <section class="card flex items-center justify-between gap-4 px-4 py-3"><div><h2>{{ t('review.margin') }}</h2><p class="text-slate">{{ t('review.margin_help', ['delivered' => taka($totals->delivered), 'cost' => taka($totals->goodsCost), 'other' => taka($totals->otherExpense)]) }}</p></div><b class="text-[26px]">{{ taka($totals->margin()) }}</b></section>
            @if (! $waiting && $extra->isNotEmpty())
                <section class="flex flex-col gap-2">
                    <h2>{{ t('review.extra') }}</h2>
                    <div class="card rows">
                        @foreach ($extra->where('type', 'correction') as $row)<div class="flex justify-between gap-3 px-4 py-2"><span>{{ $row->note }}<span class="block text-[14px] text-slate">{{ day_label($row->entry_date) }}</span></span><b>{{ taka($row->amount) }}</b></div>@endforeach
                        <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-2.5"><span>{{ t('review.extra_left') }}: <b>{{ taka($over) }}</b></span>@if ($over > 0)<button type="button" data-open="extra" data-action="{{ route('trips.extra', $trip->id) }}" class="btn btn-2 btn-small">{{ t('review.extra_fix') }}</button>@endif</div>
                    </div>
                </section>
            @endif
        </div>
    </main>
    @if ($waiting)
        <x-slot:footer>
            <x-footer>
                <p class="flex-1 basis-60">{{ t($s->difference > 0 ? 'review.confirm_short' : ($s->difference < 0 ? 'review.confirm_over' : 'review.confirm_equal'), ['amount' => taka(abs($s->difference)), 'name' => $name]) }}</p>
                <form data-ajax method="post" action="{{ route('trips.confirm', $trip->id) }}" class="flex flex-wrap justify-end gap-3 max-lg:w-full">
                    <input type="hidden" name="seen_payable" value="{{ $s->payable }}"><input type="hidden" name="seen_cash" value="{{ $s->cash_in_hand }}">
                    <x-error class="w-full" />
                    <button type="button" data-open="decline" data-action="{{ route('trips.decline', $trip->id) }}" class="btn btn-2 flex-1 lg:min-w-40">{{ t('review.decline') }}</button>
                    <button class="btn flex-1 lg:min-w-40">{{ t('review.ok') }}</button>
                </form>
            </x-footer>
        </x-slot:footer>
    @endif
    <x-slot:dialogs>
        <x-dialog id="decline" :title="t('review.decline')" action="/" :save="t('review.decline_go')">
            <label class="flex flex-col gap-1"><span class="label">{{ t('review.decline_ask', ['name' => $name]) }}</span><textarea name="note" rows="3" maxlength="300" placeholder="{{ t('review.decline_example') }}" class="input h-auto py-2.5"></textarea><x-error for="note" /></label>
        </x-dialog>
        <x-dialog id="extra" :title="t('review.extra_fix')" action="/">
            <p>{{ t('review.extra_help') }}</p><x-field name="amount" :label="t('review.extra_amount')" money placeholder="৳" /><x-field name="note" :label="t('review.extra_note')" maxlength="300" />
        </x-dialog>
    </x-slot:dialogs>
</x-panel>
