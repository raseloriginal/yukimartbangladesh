@php($center = App\Models\Area::orderBy('id')->first()?->boundary[0] ?? [23.7806, 90.4070])
<x-panel :title="t('suppliers.title')" section="products" page="suppliers" :back="$listOnly ? null : route('suppliers')">
    <x-slot:action><button type="button" data-open="supplier" data-action="{{ route('suppliers.add') }}" @class(['btn', 'max-lg:hidden' => ! $listOnly])>{{ t('suppliers.add') }}</button></x-slot:action>
    <main class="grid content-start gap-5 p-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.75fr)] lg:gap-8 lg:px-8 lg:py-4">
        @if ($suppliers->isEmpty())
            <div class="lg:col-span-2"><x-empty :title="t('suppliers.empty')" :help="t('suppliers.empty_help')" /></div>
        @else
            <div @class(['card rows self-start', 'max-lg:hidden' => ! $listOnly])>
                @foreach ($suppliers as $supplier)
                    <a href="{{ route('suppliers.show', $supplier->id) }}" @class(['flex items-center justify-between gap-3 px-4 py-2.5', 'lg:bg-pond-light' => $supplier->id === $chosen->id])>
                        <span><b class="text-[17px]">{{ $supplier->name }}</b><span class="block text-[14px]">{{ t('suppliers.count', ['n' => $supplier->products_count]) }}</span></span>
                        @unless ($supplier->active)<x-active :on="false" />@endunless
                    </a>
                @endforeach
            </div>
            <div @class(['flex flex-col gap-4', 'max-lg:hidden' => $listOnly])>
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div><h2 class="text-[22px]">{{ $chosen->name }}</h2><p class="text-slate">{{ phone_label($chosen->phone) }}</p></div>
                    <div class="flex flex-wrap gap-3">
                        <a href="tel:{{ $chosen->phone }}" aria-label="{{ t('call') }}" class="btn btn-2 btn-icon"><x-icon name="phone" size="22" /></a>
                        <button type="button" data-open="supplier" data-mode="edit" data-action="{{ route('suppliers.update', $chosen->id) }}" data-fill="{{ json_encode($chosen->only('name', 'phone', 'lat', 'lng', 'active')) }}" class="btn btn-2">{{ t('change') }}</button>
                        <x-new-password-button :user="$chosen->login" class="min-h-12" />
                    </div>
                </div>
                <h2>{{ t('suppliers.where') }}</h2>
                <x-map :lat="$chosen->lat" :lng="$chosen->lng" />
                <div class="flex items-center justify-between gap-3"><h2>{{ t('suppliers.products') }}</h2><a href="{{ route('prices') }}" class="btn btn-2 btn-small">{{ t('suppliers.edit_prices') }}</a></div>
                @if ($chosen->products->isEmpty())
                    <p class="card px-4 py-3">{{ t('suppliers.no_products') }}</p>
                @else
                    <div class="card grid lg:grid-cols-2 lg:gap-x-px lg:bg-line">
                        @foreach ($chosen->products->sortBy('id') as $product)
                            <div class="flex items-center justify-between gap-3 border-b border-line bg-white px-3 py-1.5"><x-product-name :name="$product->name" :unit="$product->unit" :photo="$product->photoUrl()" /><b>{{ taka($product->pivot->cost_price) }}</b></div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif
    </main>
    <x-slot:dialogs>
        <x-dialog id="supplier" :title="t('suppliers.add')" :edit="t('suppliers.edit')" :action="route('suppliers.add')" :save="t('suppliers.save')">
            <x-field name="name" :label="t('suppliers.name')" maxlength="100" />
            <div data-only="add" class="flex flex-col gap-1"><x-field name="phone" :label="t('add_order.phone')" inputmode="tel" /><p class="text-[14px] text-slate">{{ t('suppliers.login_note') }}</p></div>
            <div class="flex flex-col gap-1"><span class="label">{{ t('map.pick') }}</span><x-map pick :$center /></div>
            <div data-only="edit" hidden><x-switch :label="t('suppliers.active')" /></div>
        </x-dialog>
        <x-login-details />
    </x-slot:dialogs>
</x-panel>
