@php($center = App\Models\Area::orderBy('id')->first()?->boundary[0] ?? [23.7806, 90.4070])
<x-panel :title="t('own_store.title')" section="products" page="own-store" :help="$store ? t('own_store.help') : null">
    @if ($store)<x-slot:action><button type="button" data-open="lot" data-action="{{ route('lots.add', $store->id) }}" data-fill="{{ json_encode(['bought_on' => now()->toDateString()]) }}" class="btn">{{ t('own_store.buy') }}</button></x-slot:action>
    @endif
    <main class="flex flex-col gap-4 p-4 lg:px-8 lg:py-4">
        @if (! $store)
            <x-empty :title="t('own_store.empty')" :help="t('own_store.empty_help')"><button type="button" data-open="store" data-action="{{ route('own-store.save') }}" class="btn">{{ t('own_store.add') }}</button></x-empty>
        @else
            <div class="flex flex-wrap items-center gap-3">
                @foreach ($stores as $one)
                    <a href="{{ route('own-store', $one->id) }}" @if ($one->id === $store->id) aria-current="page" @endif @class(['flex min-h-12 items-center rounded-box border-2 bg-white px-4', 'border-pond font-bold text-pond' => $one->id === $store->id, 'border-line' => $one->id !== $store->id])>{{ $one->name }}</a>
                @endforeach
                <button type="button" data-open="store" data-mode="edit" data-action="{{ route('own-store.save', $store->id) }}" data-fill="{{ json_encode($store->only('name', 'lat', 'lng')) }}" class="btn btn-2 btn-small">{{ t('own_store.edit') }}</button>
                <button type="button" data-open="store" data-action="{{ route('own-store.save') }}" class="btn btn-2 btn-small">{{ t('own_store.add') }}</button>
            </div>
            @if ($lots->isEmpty())
                <x-empty :title="t('own_store.no_lots')" :help="t('own_store.no_lots_help')" />
            @else
                <div class="card -mx-4 max-lg:rounded-none max-lg:border-x-0 lg:mx-0">
                    <table class="table stack">
                        <thead><tr><th>{{ t('own_store.product') }}</th><th>{{ t('own_store.when') }}</th>@foreach (['cost', 'bought', 'left', 'value'] as $head)<th class="num">{{ t('own_store.'.$head) }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach ($lots as $lot)
                                <tr>
                                    <td><x-product-name :name="$lot->product->name" :unit="$lot->product->unit" :photo="$lot->product->photoUrl()" /></td>
                                    <td data-label="{{ t('own_store.when') }}">{{ day_label($lot->bought_on) }}</td>
                                    <td class="num" data-label="{{ t('own_store.cost') }}">{{ taka(intdiv($lot->total_cost, $lot->quantity)) }}</td>
                                    <td class="num" data-label="{{ t('own_store.bought') }}">{{ t('count', ['n' => $lot->quantity]) }}</td>
                                    <td class="num font-bold" data-label="{{ t('own_store.left') }}">{{ $lot->remaining ? t('count', ['n' => $lot->remaining]) : t('own_store.finished') }}</td>
                                    <td class="num font-bold" data-label="{{ t('own_store.value') }}">{{ taka($lot->remaining_cost) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot><tr class="border-t-4 border-double border-ink text-[18px] font-bold"><td colspan="5" class="max-lg:hidden!">{{ t('own_store.total') }}</td><td class="num py-3!" data-label="{{ t('own_store.total') }}">{{ taka($lots->sum('remaining_cost')) }}</td></tr></tfoot>
                    </table>
                </div>
            @endif
        @endif
    </main>
    <x-slot:dialogs>
        <x-dialog id="store" :title="t('own_store.add')" :edit="t('own_store.edit')" :action="route('own-store.save')">
            <x-field name="name" :label="t('own_store.name')" maxlength="100" />
            <div class="flex flex-col gap-1"><span class="label">{{ t('own_store.where') }}</span><x-map pick kind="own_store" :$center /></div>
        </x-dialog>
        <x-dialog id="lot" :title="t('own_store.buy')" action="/">
            <x-field name="product_id" :label="t('own_store.product')"><option value="">{{ t('own_store.pick') }}</option>@foreach ($products as $product)<option value="{{ $product->id }}">{{ $product->name }} {{ $product->unit }}</option>@endforeach</x-field>
            <div class="grid grid-cols-2 gap-3"><x-field name="quantity" :label="t('own_store.quantity')" money /><x-field name="cost_price" :label="t('own_store.cost_each')" placeholder="৳" money /></div>
            <x-field name="bought_on" type="date" :label="t('own_store.when')" :max="now()->toDateString()" />
        </x-dialog>
    </x-slot:dialogs>
</x-panel>
