@php($newOnes = (int) ($counts['new'] ?? 0))
<x-panel :title="t('orders.title')" section="orders" page="orders" live :help="$newOnes ? t('orders.to_call', ['n' => $newOnes]) : null">
    <x-slot:action><a href="{{ route('orders.create') }}" class="btn"><x-icon name="plus" width="3" />{{ t('nav.new_order') }}</a></x-slot:action>

    <nav aria-label="{{ t('orders.status') }}" class="noscroll flex flex-none overflow-x-auto border-b border-line bg-white px-2 lg:mt-3 lg:bg-transparent lg:px-8">
        @foreach ([null, ...App\Http\Controllers\Partner\OrderController::STATUSES] as $tab)
            <a href="{{ request()->fullUrlWithQuery(['status' => $tab, 'page' => null]) }}" @if ($tab === $status) aria-current="page" @endif
               @class(['flex h-12 flex-none items-center gap-2 border-b-4 px-3', 'border-pond font-bold text-pond' => $tab === $status, 'border-transparent' => $tab !== $status])>
                {{ $tab ? t('status.'.$tab) : t('orders.all') }}
                <span @class(['rounded-full px-2 text-[14px] text-ink', 'bg-marigold' => $tab === 'new' && $newOnes, 'bg-pale' => $tab !== 'new' || ! $newOnes])>{{ $tab ? $counts[$tab] ?? 0 : $counts->sum() }}</span>
            </a>
        @endforeach
    </nav>

    <main class="flex flex-col gap-4 lg:px-8 lg:py-4">
        <details class="group border-b border-line bg-white lg:border-0 lg:bg-transparent" @if ($filtered) open @endif>
            <summary class="flex min-h-12 list-none items-center gap-2 px-4 font-semibold text-pond lg:hidden"><x-icon name="search" />{{ t('orders.filter') }}</summary>
            <form class="grid gap-3 px-4 pb-4 lg:grid-cols-[1fr_1fr_1fr_1.6fr_auto] lg:items-end lg:p-0">
                @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
                <x-field name="day" :label="t('orders.day')" data-auto-submit>
                    <option value="">{{ t('days.all') }}</option>
                    @foreach (['today', 'tomorrow', 'yesterday'] as $day)<option value="{{ $day }}" @selected(request('day') === $day)>{{ t('days.'.$day) }}</option>@endforeach
                </x-field>
                <x-field name="area" :label="t('orders.area')" data-auto-submit>
                    <option value="">{{ t('orders.all_areas') }}</option>
                    @foreach ($areas as $area)<option value="{{ $area->id }}" @selected(request('area') == $area->id)>{{ $area->name }}</option>@endforeach
                </x-field>
                <x-field name="slot" :label="t('orders.slot')" data-auto-submit>
                    <option value="">{{ t('orders.all_slots') }}</option>
                    @foreach ($slots as $slot)<option value="{{ $slot->id }}" @selected(request('slot') == $slot->id)>{{ $slot->label() }}</option>@endforeach
                </x-field>
                <x-field name="q" type="search" :label="t('orders.search')" :value="request('q')" />
                <button class="btn btn-2">{{ t('search') }}</button>
            </form>
        </details>

        @if ($orders->isEmpty())
            <div class="px-4 lg:px-0">
                @if ($filtered || $status)
                    <x-empty :title="t('orders.none_found')" :help="t('orders.none_found_help')"><a href="{{ route('orders') }}" class="btn btn-2">{{ t('orders.show_all') }}</a></x-empty>
                @else
                    <x-empty :title="t('orders.empty')" :help="t('orders.empty_help')"><a href="{{ route('orders.create') }}" class="btn">{{ t('nav.new_order') }}</a></x-empty>
                @endif
            </div>
        @else
            <div class="card hidden lg:block">
                <table class="table">
                    <thead><tr>
                        @foreach (['customer', 'products', 'slot', 'area', 'status'] as $head)<th>{{ t('orders.'.$head) }}</th>@endforeach
                        <th class="num">{{ t('orders.total') }}</th><th></th>
                    </tr></thead>
                    <tbody>
                        @foreach ($orders as $order)
                            <tr data-key="row-{{ $order->id }}" data-newest="{{ $order->number }}" @class(['relative', 'bg-marigold-light' => $order->status === 'new'])>
                                <td class="py-2!"><a href="{{ route('orders.show', $order->id) }}" class="font-bold after:absolute after:inset-0">{{ $order->name }}</a>
                                    <div class="text-[14px] whitespace-nowrap text-slate">{{ phone_label($order->phone) }}, {{ t('orders.number', ['n' => $order->number]) }}</div></td>
                                <td>{{ $order->itemsLabel() }}</td>
                                <td class="whitespace-nowrap">{{ $order->slotLabel() }}</td>
                                <td class="whitespace-nowrap">{{ $order->area->name }}</td>
                                <td>
                                    <div class="flex flex-col items-start gap-1 py-1">
                                        <x-status :status="$order->status" /><x-payment :$order />
                                        @if (in_array($order->status, App\Models\Order::EDITABLE, true) && $order->customer_due > 0)<span class="text-[14px] font-semibold">{{ t('orders.old_due_amount', ['due' => taka((int) $order->customer_due)]) }}</span>@endif
                                    </div>
                                </td>
                                <td class="num text-[17px] font-bold">{{ taka($order->final_total ?? $order->total) }}</td>
                                <td class="w-0"><a href="tel:{{ $order->phone }}" aria-label="{{ t('call') }}: {{ $order->name }}" class="btn btn-2 btn-icon relative z-1"><x-icon name="phone" size="22" /></a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <ul class="lg:hidden">
                @foreach ($orders as $order)
                    <li data-key="card-{{ $order->id }}" @class(['relative flex items-center gap-3 border-b border-line px-4 py-2.5', 'bg-marigold-light' => $order->status === 'new', 'bg-white' => $order->status !== 'new'])>
                        <div class="min-w-0 flex-1">
                            <div class="flex justify-between gap-3"><a href="{{ route('orders.show', $order->id) }}" class="text-[17px] font-bold after:absolute after:inset-0">{{ $order->name }}</a><b class="text-[18px]">{{ taka($order->final_total ?? $order->total) }}</b></div>
                            <div class="text-[15px]">{{ $order->itemsLabel() }}</div>
                            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1"><span class="text-[15px] text-slate">{{ $order->slotLabel() }}</span><span class="ml-auto flex flex-wrap justify-end gap-1"><x-status :status="$order->status" /><x-payment :$order /></span></div>
                            @if (in_array($order->status, App\Models\Order::EDITABLE, true) && $order->customer_due > 0)<div class="text-[15px] font-semibold">{{ t('orders.old_due_amount', ['due' => taka((int) $order->customer_due)]) }}</div>@endif
                        </div>
                        <a href="tel:{{ $order->phone }}" aria-label="{{ t('call') }}: {{ $order->name }}" class="btn btn-2 btn-icon relative z-1"><x-icon name="phone" size="22" /></a>
                    </li>
                @endforeach
            </ul>
            <x-pager :pages="$orders" />
        @endif
    </main>
</x-panel>
