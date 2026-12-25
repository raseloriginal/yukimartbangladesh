<x-panel :title="t('settings.title')" section="settings" page="settings">
    <main class="grid content-start gap-6 p-4 lg:grid-cols-[minmax(0,1.13fr)_minmax(0,1fr)] lg:gap-8 lg:px-8 lg:py-4">
        <div class="flex flex-col gap-6">
            <section class="flex flex-col items-start gap-2.5">
                <h2>{{ t('settings.site') }}</h2>
                <div class="card flex w-full flex-wrap items-center gap-x-4 gap-y-3 px-4 py-3">
                    <a href="{{ $link }}" target="_blank" rel="noopener" class="min-w-0 flex-1 basis-52 font-bold break-all text-blue underline">{{ $link }}</a>
                    <a href="{{ route('settings.qr') }}" download class="btn btn-2"><x-icon name="down" />{{ t('settings.qr') }}</a>
                </div>
                <p>{{ t('settings.qr_help') }}</p>
            </section>
            <section class="flex flex-col items-start gap-2.5">
                <h2>{{ t('settings.slots') }}</h2>
                <div class="card w-full">
                    @if ($slots->isEmpty())<p class="px-4 py-3">{{ t('settings.no_slots') }}</p>@else
                    <table class="table stack">
                        <thead><tr>@foreach (['time', 'which_days', 'last_order', 'status'] as $head)<th>{{ t('settings.'.$head) }}</th>@endforeach<th></th></tr></thead>
                        <tbody>
                            @foreach ($slots as $slot)
                                <tr>
                                    <td class="py-2! font-bold lg:whitespace-nowrap">{{ $slot->label() }}</td>
                                    <td data-label="{{ t('settings.which_days') }}">{{ count($slot->days) === 7 ? t('days.every') : collect($slot->days)->sort()->map(fn ($day) => t('weekdays.'.$day))->implode(', ') }}</td>
                                    <td data-label="{{ t('settings.last_order') }}">{{ clock(Illuminate\Support\Carbon::parse($slot->starts_at)->subMinutes(App\Services\Slots::CLOSES_BEFORE_MINUTES)) }}</td>
                                    <td data-label="{{ t('settings.status') }}"><x-active :on="$slot->active" /></td>
                                    <td class="lg:w-0 max-lg:justify-end!"><button type="button" data-open="slot" data-mode="edit" data-action="{{ route('settings.slot', $slot->id) }}" data-fill="{{ json_encode(['name' => $slot->name, 'starts_at' => substr($slot->starts_at, 0, 5), 'ends_at' => substr($slot->ends_at, 0, 5), 'days[]' => $slot->days, 'active' => $slot->active]) }}" class="btn btn-2 btn-small">{{ t('change') }}</button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>@endif
                </div>
                <button type="button" data-open="slot" data-action="{{ route('settings.slot') }}" data-fill="{{ json_encode(['days[]' => range(0, 6)]) }}" class="btn btn-2">{{ t('settings.add_slot') }}</button>
            </section>
            <section class="flex flex-col items-start gap-2.5">
                <h2>{{ t('settings.coupons') }}</h2>
                <div class="card w-full">
                    @if ($coupons->isEmpty())<p class="px-4 py-3">{{ t('settings.no_coupons') }}</p>@else
                    <table class="table stack">
                        <thead><tr><th>{{ t('settings.coupon') }}</th><th class="num">{{ t('settings.discount') }}</th><th class="num">{{ t('settings.min') }}</th><th>{{ t('settings.expires') }}</th><th>{{ t('settings.status') }}</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($coupons as $coupon)
                                @php($value = $coupon->type === 'percent' ? $coupon->value.'%' : taka($coupon->value))
                                <tr>
                                    <td class="py-2! font-bold">{{ $coupon->code }}</td>
                                    <td class="num" data-label="{{ t('settings.discount') }}">{{ $value }}</td>
                                    <td class="num" data-label="{{ t('settings.min') }}">{{ taka($coupon->min_order) }}</td>
                                    <td data-label="{{ t('settings.expires') }}">{{ day_label($coupon->expires_on, false) }}</td>
                                    <td data-label="{{ t('settings.status') }}">@if ($coupon->active && $coupon->expires_on->isBefore(today()))<x-chip tone="off" icon="clock">{{ t('settings.expired') }}</x-chip>@else<x-active :on="$coupon->active" />@endif</td>
                                    <td class="lg:w-0 max-lg:justify-end!"><button type="button" data-open="coupon" data-mode="edit" data-action="{{ route('settings.coupon', $coupon->id) }}" data-fill="{{ json_encode(['code' => $coupon->code, 'type' => $coupon->type, 'value' => trim($value, '%'), 'min_order' => taka($coupon->min_order), 'expires_on' => $coupon->expires_on->toDateString(), 'active' => $coupon->active]) }}" class="btn btn-2 btn-small">{{ t('change') }}</button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>@endif
                </div>
                <button type="button" data-open="coupon" data-action="{{ route('settings.coupon') }}" class="btn btn-2">{{ t('settings.add_coupon') }}</button>
                <p>{{ t('settings.coupon_note') }}</p>
            </section>
        </div>
        <form id="costs" data-ajax method="post" action="{{ route('settings.costs') }}" class="flex flex-col gap-6" novalidate>
            <section class="flex flex-col gap-2.5">
                <h2>{{ t('settings.costs') }}</h2>
                <div class="card rows">
                    @forelse ($areas as $area)
                        <div class="flex flex-col gap-1.5 px-4 py-2">
                            <label class="flex items-center justify-between gap-3"><b>{{ $area->name }}</b><input name="cost[{{ $area->id }}]" value="{{ $area->delivery_cost === null ? '' : taka($area->delivery_cost) }}" inputmode="numeric" autocomplete="off" class="input input-money w-[120px]"></label>
                            @if ($area->delivery_cost === null)<p class="-mx-2 flex gap-2 rounded-box border border-marigold bg-marigold-light px-3 py-2 font-semibold"><x-icon name="alert" class="mt-0.5" />{{ t('settings.cost_missing') }}</p>@endif
                            <x-error for="cost[{{ $area->id }}]" />
                        </div>
                    @empty<p class="px-4 py-3">{{ t('settings.no_areas') }}</p>@endforelse
                </div>
            </section>
            <section class="flex flex-col gap-2.5">
                <h2>{{ t('settings.free') }}</h2>
                <x-field name="free_min" :label="t('settings.free_min')" :value="$freeMin ? taka($freeMin) : ''" money />
                <p>{{ t('settings.free_off') }} {{ t('settings.free_note') }}</p>
            </section>
            <x-error />
        </form>
    </main>
    <x-slot:footer><x-footer><button form="costs" class="btn max-lg:w-full">{{ t('save') }}</button></x-footer></x-slot:footer>
    <x-slot:dialogs>
        <x-dialog id="slot" :title="t('settings.add_slot')" :edit="t('settings.edit_slot')" :action="route('settings.slot')">
            <x-field name="name" :label="t('settings.slot_name')" maxlength="50" />
            <div class="grid grid-cols-2 gap-3"><x-field name="starts_at" type="time" :label="t('settings.starts')" /><x-field name="ends_at" type="time" :label="t('settings.ends')" /></div>
            <fieldset class="flex flex-col gap-1"><legend class="label mb-1">{{ t('settings.which_days') }}</legend>
                <div class="grid grid-cols-3 gap-2 lg:grid-cols-4">@foreach (t('weekdays') as $day => $name)<label class="flex min-h-12 items-center gap-2 rounded-box border border-line px-2.5 has-checked:border-pond has-checked:bg-pond-light"><input type="checkbox" name="days[]" value="{{ $day }}" class="size-5 accent-pond">{{ $name }}</label>@endforeach</div>
                <x-error for="days" />
            </fieldset>
            <div data-only="edit" hidden><x-switch :label="t('settings.slot_active')" /></div>
        </x-dialog>
        <x-dialog id="coupon" :title="t('settings.add_coupon')" :edit="t('settings.edit_coupon')" :action="route('settings.coupon')">
            <x-field name="code" :label="t('settings.coupon_code')" maxlength="30" />
            <div class="grid grid-cols-2 items-end gap-3">
                <x-field name="type" :label="t('settings.coupon_type')"><option value="fixed">{{ t('settings.fixed') }}</option><option value="percent">{{ t('settings.percent') }}</option></x-field>
                <label class="flex flex-col gap-1"><span class="label"><span data-type="fixed">{{ t('settings.value_fixed') }}</span><span data-type="percent" hidden>{{ t('settings.value_percent') }}</span></span><input name="value" inputmode="numeric" autocomplete="off" class="input input-money"></label>
            </div>
            <x-error for="value" />
            <x-field name="min_order" :label="t('settings.min_order')" money />
            <x-field name="expires_on" type="date" :label="t('settings.expires')" />
            <div data-only="edit" hidden><x-switch :label="t('settings.coupon_active')" /></div>
        </x-dialog>
    </x-slot:dialogs>
</x-panel>
