<x-trip-page :title="t('shop.checkout')" :back="route('shop.bag')" entry="shop">
    <form id="checkout" data-shop="checkout" data-ajax data-busy-text="sending" data-offline-text="offline_order" method="post" action="{{ route('shop.checkout') }}" class="flex flex-col gap-7" novalidate>
        <section data-me hidden class="card flex flex-col gap-2 p-4">
            <div class="flex items-center justify-between gap-3"><h2 class="text-[18px]">{{ t('shop.me') }}</h2><button type="button" data-me-change class="min-h-11 flex-none px-2 font-semibold text-pond underline">{{ t('change') }}</button></div>
            <p><b data-me-name></b>, <span data-me-phone></span></p>
            <p data-me-address></p>
            <p data-me-area class="flex items-center gap-1.5 text-[14px] text-slate"><x-icon name="locate" size="16" /><span></span></p>
            <p data-me-pin class="flex items-center gap-1.5 text-[14px] font-semibold text-green"><x-icon name="check-circle" />{{ t('shop.here_done') }}</p>
            <button type="button" data-me-forget class="min-h-11 self-start text-[14px] font-semibold text-slate underline">{{ t('shop.me_forget') }}</button>
        </section>
        <section data-you class="flex flex-col gap-3"><h2 class="text-[20px]">{{ t('shop.you') }}</h2>
            <x-field name="name" :label="t('shop.name')" autocomplete="name" maxlength="100" />
            <x-field name="phone" type="tel" :label="t('shop.phone')" inputmode="tel" autocomplete="tel" />
        </section>
        <section data-where class="flex flex-col gap-3"><h2 class="text-[20px]">{{ t('shop.where') }}</h2>
            {{-- The area was chosen on the way in, so it is only told, not asked again. --}}
            <p data-area-line hidden class="flex items-center justify-between gap-3 rounded-box border border-line bg-white py-1 pr-2 pl-4"><span class="flex min-w-0 items-center gap-2"><x-icon name="locate" size="18" class="flex-none text-pond" /><b data-area-text class="truncate"></b></span><button type="button" data-area-change class="min-h-11 flex-none px-2 font-semibold text-pond underline">{{ t('change') }}</button></p>
            <fieldset data-area-pick class="flex flex-col gap-1"><legend class="label mb-1">{{ t('shop.area') }}</legend>
                <div class="grid grid-cols-2 gap-2">@foreach ($areas as $area)<x-choice name="area_id" :value="$area->id" :label="$area->name"  />@endforeach<x-choice name="area_id" value="0" :label="t('shop.other_area')" /></div>
                <x-error for="area_id" /></fieldset>
            <div data-other hidden class="flex flex-col gap-3"><x-field name="area_name" :label="t('shop.area_name')" :placeholder="t('shop.area_name_hint')" maxlength="100" />
                <p class="flex gap-2 rounded-box border border-line bg-white px-4 py-3"><x-icon name="phone" class="mt-0.5 text-pond" />{{ t('shop.other_help') }}</p></div>
            <div data-place class="flex flex-col gap-3">
            <x-field name="address" :label="t('shop.address')" autocomplete="street-address" maxlength="300" />
            <x-field name="landmark" :label="t('shop.landmark')" :placeholder="t('shop.landmark_hint')" maxlength="300" />
            <input type="hidden" name="lat"><input type="hidden" name="lng">
            <button type="button" data-here class="btn btn-2"><x-icon name="locate" size="22" /><span>{{ t('shop.here') }}</span></button>
            <p data-here-done hidden class="flex flex-wrap items-center justify-between gap-2"><b class="flex items-center gap-2 text-green"><x-icon name="check-circle" size="22" />{{ t('shop.here_done') }}</b><button type="button" data-here-undo class="min-h-11 font-semibold text-pond underline">{{ t('shop.here_undo') }}</button></p>
            <x-error for="lat" />
            <p data-here-help class="text-[14px] text-slate">{{ t('shop.here_help') }}</p>
            </div>
        </section>
        <section class="flex flex-col gap-3"><h2 class="text-[20px]">{{ t('shop.when') }}</h2>
            <p data-slots-note></p>
            <div data-slots role="radiogroup" aria-label="{{ t('shop.when') }}" class="flex flex-col gap-2"></div>
            <x-error for="slot" />
        </section>
        <section data-coupon hidden class="flex flex-col gap-3"><h2 class="text-[20px]">{{ t('shop.coupon') }}</h2>
            <input type="hidden" name="coupon">
            <div data-coupon-form class="flex items-end gap-2"><label class="flex min-w-0 flex-1 flex-col gap-1"><span class="label">{{ t('shop.coupon_label') }}</span><input data-coupon-code maxlength="30" autocomplete="off" class="input"></label><button type="button" data-coupon-use class="btn btn-2">{{ t('shop.coupon_use') }}</button></div>
            <div data-coupon-on hidden class="flex flex-col gap-1"><p class="flex flex-wrap items-center justify-between gap-2"><b class="flex items-center gap-2 text-green"><x-icon name="check-circle" size="22" /><span role="status" data-coupon-text></span></b><button type="button" data-coupon-drop class="min-h-11 font-semibold text-pond underline">{{ t('shop.coupon_drop') }}</button></p>
                <p class="text-[14px] text-slate">{{ t('settings.coupon_note') }}</p></div>
            <x-error for="coupon" />
        </section>
        <section class="flex flex-col gap-3"><h2 class="text-[20px]">{{ t('shop.cost') }}</h2>
            <x-totals live><div data-lines class="rows"></div><div class="border-t border-line"><div data-discount hidden class="border-b border-line"><x-total-row :label="t('shop.coupon_row')" live="discount" /></div><x-total-row :label="t('shop.delivery')" live="delivery" /></div></x-totals>
            <div data-left-out hidden class="flex gap-2 rounded-box border border-marigold bg-marigold-light px-4 py-3"><x-icon name="alert" class="mt-0.5" /><span></span></div>
            <p data-cost-later hidden></p>
            <p class="flex items-center gap-2.5 font-semibold"><x-icon name="cash" size="22" class="text-pond" />{{ t('shop.cash') }}</p>
            <p data-note role="status" hidden class="flex gap-2 rounded-box border border-marigold bg-marigold-light px-4 py-3 font-semibold"><x-icon name="alert" class="mt-0.5" />{{ t('shop.coupon_check') }}</p>
            <x-error />
        </section>
    </form>
    <x-slot:footer><button form="checkout" class="btn min-h-13 text-[18px]">{{ t('shop.place') }}</button></x-slot:footer>
    <x-slot:dialogs>
        <dialog id="slot-closed" aria-labelledby="slot-closed-title" class="dialog">
            <div class="flex flex-col gap-3.5">
                <div class="flex gap-3 rounded-box border border-marigold bg-marigold-light px-3.5 py-3"><x-icon name="alert" class="mt-1" /><div><h2 id="slot-closed-title" class="text-[20px]"></h2><p>{{ t('shop.closed_help') }}</p></div></div>
                <div data-next-slots class="flex flex-col gap-2"></div>
                <button form="checkout" class="btn min-h-13 text-[18px]">{{ t('shop.place_then') }}</button>
            </div>
        </dialog>
        <template id="slot-choice"><x-choice name="slot" value="" label="" /></template>
        <template id="total-line"><div class="flex"><span data-put="name" class="flex flex-1 items-center px-4 py-2.5"></span><span data-put="sum" class="w-[148px] flex-none border-l border-line px-4 py-2.5 text-right text-[17px] font-semibold"></span></div></template>
        @include('shop._data')
    </x-slot:dialogs>
</x-trip-page>
