<x-panel :title="t('customers.title')" section="orders" page="customers" :back="$chosen ? route('customers') : null">
    <main class="grid content-start gap-5 p-4 lg:grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)] lg:gap-8 lg:px-8 lg:py-4">
        <div @class(['flex flex-col gap-4', 'max-lg:hidden' => $chosen])>
            <form action="{{ route('customers') }}" class="flex items-end gap-3"><div class="flex-1"><x-field name="q" type="search" :label="t('customers.search')" :value="request('q')" /></div><button class="btn btn-2">{{ t('search') }}</button></form>
            @if ($customers->isEmpty())
                <x-empty :title="request('q') ? t('customers.none_found') : t('customers.empty')" :help="request('q') ? null : t('customers.empty_help')" />
            @else
                <div class="card -mx-4 max-lg:rounded-none max-lg:border-x-0 lg:mx-0">
                    <table class="table stack">
                        <thead><tr>@foreach (['customer', 'location', 'number'] as $head)<th>{{ t('customers.'.$head) }}</th>@endforeach<th class="num">{{ t('customers.due') }}</th></tr></thead>
                        <tbody>
                            @foreach ($customers as $customer)
                                <tr @class(['relative', 'bg-pond-light' => $chosen?->id === $customer->id])>
                                    <td class="py-1.5!"><div><a href="{{ route('customers.show', [$customer->id, 'q' => request('q')]) }}" class="font-bold after:absolute after:inset-0">{{ $customer->name }}</a><div class="text-[14px] text-slate">{{ phone_label($customer->phone) }}, {{ $customer->area->name }}</div></div></td>
                                    <td data-label="{{ t('customers.location') }}">{{ t($customer->lat !== null ? 'orders.location_saved' : 'orders.location_missing') }}</td>
                                    <td data-label="{{ t('customers.number') }}">@if ($customer->verified_at){{ t('customers.verified') }}@else<x-chip tone="part" icon="alert">{{ t('customers.unverified') }}</x-chip>@endif</td>
                                    <td class="num font-bold" data-label="{{ t('customers.due') }}">{{ taka((int) $customer->due) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <x-pager :pages="$customers" />
            @endif
        </div>
        @if ($chosen)
            <div class="flex flex-col gap-4">
                <div class="flex items-start justify-between gap-3">
                    <div><h2 class="text-[22px]">{{ $chosen->name }}</h2><p class="text-slate">{{ phone_label($chosen->phone) }}</p></div>
                    <div class="flex gap-3">
                        <a href="tel:{{ $chosen->phone }}" aria-label="{{ t('call') }}" class="btn btn-2 btn-icon"><x-icon name="phone" size="22" /></a>
                        <button type="button" data-open="customer" data-action="{{ route('customers.update', $chosen->id) }}" data-fill="{{ json_encode($chosen->only('name', 'area_id', 'address', 'landmark')) }}" class="btn btn-2">{{ t('change') }}</button>
                    </div>
                </div>
                <dl class="card rows">
                    @foreach ([t('orders.area') => $chosen->area->name, t('orders.address') => $chosen->address, t('orders.landmark') => $chosen->landmark, t('orders.location') => t($chosen->lat !== null ? 'orders.location_saved' : 'orders.location_missing')] as $label => $value)
                        <div class="flex gap-4 px-4 py-2.5"><dt class="w-[100px] flex-none text-slate">{{ $label }}</dt><dd class="font-semibold">{{ $value }}</dd></div>
                    @endforeach
                    <div class="flex items-center gap-4 px-4 py-2.5"><dt class="w-[100px] flex-none text-slate">{{ t('customers.number') }}</dt><dd class="flex-1 font-semibold">
                        @if ($chosen->verified_at){{ t('customers.verified_by_call') }}@else
                            <form data-ajax method="post" action="{{ route('customers.verify', $chosen->id) }}" class="flex flex-wrap items-center justify-between gap-2"><x-chip tone="part" icon="alert">{{ t('customers.unverified') }}</x-chip><button class="btn btn-2 btn-small">{{ t('customers.verify') }}</button><x-error /></form>
                        @endif</dd></div>
                    <div class="flex gap-4 px-4 py-2.5"><dt class="w-[100px] flex-none text-slate">{{ t('customers.due') }}</dt><dd class="font-bold">{{ taka((int) $chosen->due) }}</dd></div>
                </dl>
                <h2>{{ t('customers.orders') }}</h2>
                <div class="card rows">
                    @forelse ($orders as $order)
                        <a href="{{ route('orders.show', $order->id) }}" class="flex items-center gap-3 px-4 py-2.5">
                            <span class="min-w-0 flex-1"><b>{{ day_label($order->delivery_date) }}</b><span class="block">{{ $order->itemsLabel() }}</span></span>
                            <span class="flex flex-col items-end gap-1"><b class="text-[17px]">{{ taka($order->final_total ?? $order->total) }}</b><x-status :status="$order->status" /><x-payment :$order /></span>
                        </a>
                    @empty<p class="px-4 py-3">{{ t('customers.no_orders') }}</p>@endforelse
                </div>
            </div>
        @endif
    </main>
    <x-slot:dialogs><x-customer-dialog :$areas /></x-slot:dialogs>
</x-panel>
