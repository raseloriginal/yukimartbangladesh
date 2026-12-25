<x-panel :title="t('trips.title')" section="delivery" page="trips" live>
    <x-slot:action><a href="{{ route('dispatch') }}" class="btn">{{ t('dispatch.go') }}</a></x-slot:action>
    <main class="flex flex-col gap-4 p-4 lg:px-8 lg:py-4">
        <h2>{{ t('trips.now') }}</h2>
        @forelse ($open as ['trip' => $trip, 'totals' => $totals])
            @php
                $left = $totals->orders - $totals->finished;
                $step = match (true) { $trip->stage === 'collecting' => 0, $trip->stage === 'submitted' => 3, $left > 0 => 1, default => 2 };
                $name = $trip->man->name;
                $declined = $trip->settlement?->status === 'declined';
            @endphp
            <article class="card">
                <div class="flex flex-wrap items-center gap-x-8 gap-y-3 px-4 pt-3.5">
                    <div class="flex-1 basis-56"><h3 class="text-[20px] font-bold">{{ $trip->area_names }}</h3><p>{{ $trip->slotLabel() }}, {{ $name }}</p></div>
                    <div><div class="text-[14px] text-slate">{{ t('trips.finished') }}</div><b class="text-[18px]">{{ t('trips.finished_of', ['all' => $totals->orders, 'n' => $totals->finished]) }}</b></div>
                    <div><div class="text-[14px] text-slate">{{ t('trips.cash') }}</div><b class="text-[18px]">{{ taka($totals->opening) }}</b></div>
                    @if ($step < 3)<button type="button" data-open="cash" data-action="{{ route('trips.cash', $trip->id) }}" data-fill="{{ json_encode(['ask' => t('trips.add_cash_to', ['name' => $name])]) }}" class="btn btn-2 max-lg:w-full">{{ t('trips.add_cash') }}</button>@endif
                </div>
                <ol class="grid grid-cols-4 gap-1.5 px-4 pt-3 pb-3.5">
                    @foreach (t('trips.steps') as $i => $label)
                        <li @if ($i === $step) aria-current="step" @endif @class(['border-t-4 pt-1 text-[14px] leading-snug lg:text-[15px]', 'border-pond' => $i <= $step, 'border-line text-slate' => $i > $step, 'font-bold' => $i === $step])>{{ $label }}</li>
                    @endforeach
                </ol>
                <div @class(['flex flex-wrap items-center justify-between gap-3 border-t px-4 py-3', 'border-marigold bg-marigold-light' => $step === 3, 'border-line' => $step !== 3])>
                    @php($key = $step === 3 ? 'to_review' : ($declined ? 'sent_back' : 'waiting'))
                    <div class="flex-1 basis-56"><b class="flex items-center gap-2">@if ($step === 3)<x-icon name="alert" />@endif{{ t("trips.$key", ['name' => $name]) }}</b><p>{{ t("trips.{$key}_help") }}</p></div>
                    @if ($step === 3)<a href="{{ route('trips.show', $trip->id) }}" class="btn max-lg:w-full">{{ t('trips.review') }}</a>@endif
                </div>
            </article>
        @empty
            <x-empty :title="t('trips.none')" :help="t('trips.none_help')" />
        @endforelse

        <h2 class="mt-3">{{ t('trips.past') }}</h2>
        @if ($past->isEmpty())
            <p class="card px-4 py-3">{{ t('trips.no_past') }}</p>
        @else
            <div class="card -mx-4 max-lg:rounded-none max-lg:border-x-0 lg:mx-0">
                <table class="table stack">
                    <thead><tr><th>{{ t('trips.when') }}</th><th>{{ t('trips.area') }}</th><th>{{ t('trips.man') }}</th><th class="num">{{ t('trips.orders') }}</th><th class="num">{{ t('trips.handed_in') }}</th><th>{{ t('trips.result') }}</th></tr></thead>
                    <tbody>
                        @foreach ($past as $trip)
                            <tr class="relative">
                                <td class="py-1.5!"><div><a href="{{ route('trips.show', $trip->id) }}" class="font-bold after:absolute after:inset-0">{{ day_label($trip->delivery_date) }}</a><div class="text-[14px] text-slate">{{ slot_label($trip->slot_name, $trip->slot_starts_at, $trip->slot_ends_at) }}</div></div></td>
                                <td data-label="{{ t('trips.area') }}">{{ $trip->area_names }}</td><td data-label="{{ t('trips.man') }}">{{ $trip->man->name }}</td>
                                <td class="num" data-label="{{ t('trips.orders') }}">{{ t('count', ['n' => $trip->orders_count]) }}</td><td class="num font-bold" data-label="{{ t('trips.handed_in') }}">{{ taka($trip->settlement->cash_in_hand) }}</td>
                                <td data-label="{{ t('trips.result') }}"><x-result :difference="$trip->settlement->difference" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-pager :pages="$past" />
        @endif
    </main>
    <x-slot:dialogs>
        <x-dialog id="cash" :title="t('trips.add_cash')" action="/" :save="t('trips.add_cash')"><b data-text="ask" class="text-[18px]"></b><x-field name="amount" :label="t('trips.amount')" money placeholder="৳" /></x-dialog>
    </x-slot:dialogs>
</x-panel>
