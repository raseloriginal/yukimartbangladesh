<x-panel :title="t('dues.title')" :help="t('dues.help', ['n' => $people])" section="money" page="dues" :back="$listOnly ? null : route('dues')">
    <main class="grid content-start gap-5 p-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.5fr)] lg:gap-8 lg:px-8 lg:py-4">
        <div @class(['flex flex-col gap-4', 'max-lg:hidden' => ! $listOnly])>
            <div class="flex items-center justify-between rounded-box border border-marigold bg-marigold-light px-4 py-2"><b>{{ t('dues.total') }}</b><b class="text-[26px]">{{ taka($total) }}</b></div>
            <form action="{{ route('dues') }}" class="flex items-end gap-3"><div class="flex-1"><x-field name="q" type="search" :label="t('customers.search')" :value="request('q')" /></div><button class="btn btn-2">{{ t('search') }}</button></form>
            @if ($customers->isEmpty())
                <p class="card px-4 py-3.5">{{ request('q') ? t('customers.none_found') : t('dues.nobody') }}</p>
            @else
                <div class="card rows">
                    @foreach ($customers as $customer)
                        <a href="{{ route('dues.show', [$customer->id, 'q' => request('q')]) }}" @class(['flex items-center justify-between gap-3 px-4 py-2.5', 'lg:bg-pond-light' => $chosen?->id === $customer->id])>
                            <span class="min-w-0"><b class="text-[17px]">{{ $customer->name }}</b><span class="block text-[14px]">{{ phone_label($customer->phone) }}, {{ $customer->area->name }}</span><span class="block text-[14px] text-slate">{{ t('dues.since', ['date' => day_label($customer->since, false)]) }}</span></span>
                            <b class="text-[20px]">{{ taka((int) $customer->due) }}</b>
                        </a>
                    @endforeach
                </div>
                <x-pager :pages="$customers" />
            @endif
        </div>
        @if ($chosen)
            @php($due = (int) $chosen->due)
            <div @class(['flex min-w-0 flex-col gap-4', 'max-lg:hidden' => $listOnly])>
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div><h2 class="text-[22px]">{{ $chosen->name }}</h2><p class="text-slate">{{ phone_label($chosen->phone) }}, {{ $chosen->area->name }}</p></div>
                    <div class="flex gap-3"><a href="tel:{{ $chosen->phone }}" aria-label="{{ t('call') }}" class="btn btn-2 btn-icon"><x-icon name="phone" size="22" /></a>@if ($due > 0)<button type="button" data-open="receive" class="btn">{{ t('dues.receive') }}</button>@endif</div>
                </div>
                <div class="flex items-center justify-between rounded-box border border-marigold bg-marigold-light px-4 py-2.5"><b>{{ t('dues.now') }}</b><b class="text-[28px]">{{ taka($due) }}</b></div>
                <h2>{{ t('dues.history') }}</h2>
                @if ($history->isEmpty())<p class="card px-4 py-3">{{ t('dues.no_history') }}</p>@else
                    <div class="card">
                        <table class="table stack">
                            <thead><tr><th>{{ t('dues.when') }}</th><th>{{ t('dues.what') }}</th>@foreach (['order', 'paid', 'due'] as $head)<th class="num">{{ t('dues.'.$head) }}</th>@endforeach</tr></thead>
                            <tbody>
                                @foreach ($history as $row)
                                    <tr><td class="whitespace-nowrap max-lg:font-bold">{{ day_label($row->date, false) }}</td>
                                        <td class="max-lg:text-left!"><div>@if ($row->url)<a href="{{ $row->url }}" class="text-pond underline">{{ $row->what }}</a>@else{{ $row->what }}@endif
                                            @if ($row->note)<span class="block text-[14px] text-slate">{{ $row->note }}</span>@endif</div></td>
                                        <td class="num" data-label="{{ t('dues.order') }}">{{ $row->order === null ? '' : taka($row->order) }}</td><td class="num" data-label="{{ t('dues.paid') }}">{{ taka($row->paid) }}</td><td class="num font-bold" data-label="{{ t('dues.due') }}">{{ taka($row->due) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endif
    </main>
    @if ($chosen && $due > 0)
        <x-slot:dialogs><x-amount-dialog id="receive" :title="t('dues.receive_from', ['name' => $chosen->name])" :action="route('dues.receive', $chosen->id)" :max="$due" dated
            :label="t('dues.due')" :over="t('errors.over_due', ['due' => taka($due), 'typed' => ':typed'])" :left="t('dues.left')" :save="t('dues.save')" done="received" /></x-slot:dialogs>
    @endif
</x-panel>
