<x-trip-page :title="t('shop.check')" :back="route('shop')" entry="shop">
    <form data-ajax data-busy-text="looking" data-offline-text="offline_look" method="post" action="{{ route('shop.find') }}" class="flex flex-col gap-4 pt-2" novalidate>
        <label class="flex flex-col gap-2"><span class="text-[20px] font-bold">{{ t('shop.which_number') }}</span>
            <input data-my-phone name="phone" type="tel" inputmode="tel" autocomplete="tel" class="h-15 w-full rounded-box border-2 border-pond bg-white px-4 text-[24px] font-bold aria-invalid:border-red"></label>
        <x-error for="phone" /><x-error />
        <button class="btn min-h-13 text-[18px]">{{ t('shop.show_orders') }}</button>
        <p>{{ t('shop.phone_orders_too') }}</p>
    </form>
</x-trip-page>
