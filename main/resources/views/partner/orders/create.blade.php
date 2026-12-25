@php
    $config = ['products' => $products, 'lines' => [], 'areaCost' => null, 'freeMin' => $freeMin, 'coupon' => null, 'lookup' => route('customers.lookup'), 'customer' => route('customers.update', 0)];
@endphp
<x-panel :title="t('add_order.title')" section="orders" page="orders.create" :help="t('add_order.help')">
    <form id="order" data-ajax data-order data-new-order method="post" action="{{ route('orders.store') }}" class="flex flex-1 flex-col" novalidate>
        <main class="grid flex-1 content-start gap-5 p-4 lg:grid-cols-[minmax(0,1.07fr)_minmax(0,1fr)] lg:gap-8 lg:px-8 lg:py-4">
            <div class="flex flex-col gap-5">
                <div class="flex flex-col gap-1.5">
                    <label for="phone" class="font-bold">{{ t('add_order.phone') }}</label>
                    <input id="phone" name="phone" inputmode="tel" autocomplete="off" autofocus maxlength="20" class="h-15 rounded-box border-2 border-pond bg-white px-4 text-[24px] font-bold aria-invalid:border-red">
                    <x-error for="phone" />
                </div>
                <div data-known hidden class="card">
                    <div class="flex items-center gap-3 px-4 py-3">
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-1.5 text-[14px] font-semibold text-green"><x-icon name="check-circle" />{{ t('add_order.known') }}</div>
                            <b data-customer="name" class="text-[20px]"></b>
                            <div data-customer="address"></div>
                            <div data-customer="landmark" class="text-slate"></div>
                        </div>
                        <button type="button" data-open="customer" class="btn btn-2 btn-small">{{ t('change') }}</button>
                    </div>
                    <div data-has-due class="flex items-center justify-between border-t border-marigold bg-marigold-light px-4 py-2"><b>{{ t('orders.old_due') }}</b><b data-customer="due" class="text-[24px]"></b></div>
                </div>
                <fieldset data-fresh hidden disabled class="card flex flex-col gap-3 p-4">
                    <div class="flex items-center gap-1.5 font-bold"><x-icon name="user" />{{ t('add_order.new') }}</div>
                    <x-customer-fields :$areas />
                </fieldset>
                <input type="hidden" name="new_customer" value="0">
                <section class="flex flex-col gap-2.5"><h2>{{ t('add_order.add_products') }}</h2><x-product-picker /></section>
            </div>
            <div class="flex flex-col gap-5">
                <section class="flex flex-col gap-2.5"><h2>{{ t('add_order.order') }}</h2><x-order-lines /></section>
                <section class="flex flex-col gap-2.5"><h2>{{ t('orders.slot') }}</h2><x-slot-choice :$slots /></section>
                <x-totals live>
                    <x-total-row :label="t('orders.goods')" live="goods" />
                    <x-total-row :label="t('orders.delivery_cost')" live="delivery" />
                </x-totals>
                <x-error />
            </div>
        </main>
    </form>
    <x-slot:footer><x-footer><span class="hidden flex-1 lg:block">{{ t('add_order.direct') }}</span><button form="order" class="btn w-full lg:w-auto">{{ t('add_order.save') }}</button></x-footer></x-slot:footer>
    <x-slot:dialogs>
        <x-customer-dialog :$areas stay />
        <script type="application/json" id="order-config">@json($config)</script>
    </x-slot:dialogs>
</x-panel>
