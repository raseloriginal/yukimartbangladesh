@php($looks = ['taken' => ['up', ''], 'returned' => ['down', 'text-red'], 'paid' => ['check-circle', 'text-green']])
<x-supplier-page :title="t('supplier.nav.history')" :help="auth()->user()->name" page="history">
    @forelse ($days as $day)
        <section class="card">
            <div class="flex flex-wrap items-center justify-between gap-x-3 bg-pale px-4 py-2">
                <h2>{{ now()->isSameDay($day->date) ? t('days.today').', ' : '' }}{{ day_label($day->date, false) }}</h2>
                <span>{{ t('supplier.day_end') }} <b>{{ taka($day->balance) }}</b></span>
            </div>
            @foreach ($day->rows as $row)
                <div class="flex items-center gap-3 border-t border-line px-4 py-3">
                    <x-icon :name="$looks[$row->kind][0]" size="24" :class="$looks[$row->kind][1]" />
                    <div class="min-w-0 flex-1 leading-snug"><b class="text-[17px] {{ $looks[$row->kind][1] }}">{{ t('supplier.kinds.'.$row->kind) }}</b>@if ($row->text)<div class="text-[15px]">{{ $row->text }}</div>@endif</div>
                    <b class="text-[19px] {{ $looks[$row->kind][1] }}">{{ taka(abs($row->amount)) }}</b>
                </div>
            @endforeach
        </section>
    @empty
        <x-empty :title="t('supplier.no_history')" :help="t('supplier.no_history_help')" />
    @endforelse
    <x-pager :pages="$days" />
</x-supplier-page>
