<x-panel :title="t('products.title')" section="catalogue" page="admin.products" :help="t('catalogue.help', ['n' => $products->count()])">
    <x-slot:action>
        @if ($products->isNotEmpty())<a href="{{ route('admin.assign') }}" class="btn btn-2"><x-icon name="check" width="3" />{{ t('assign.button') }}</a>@endif
        <button type="button" data-open="product" data-action="{{ route('admin.products.save') }}" class="btn"><x-icon name="plus" width="3" />{{ t('products.add') }}</button>
    </x-slot:action>
    <main class="p-4 lg:px-8 lg:py-4">
        @if ($products->isEmpty())
            <x-empty :title="t('catalogue.empty')" :help="t('catalogue.empty_help')" />
        @else
            <div class="card -mx-4 overflow-x-auto max-lg:rounded-none max-lg:border-x-0 lg:mx-0">
                <table class="table stack">
                    <thead><tr><th>{{ t('products.title') }}</th><th>{{ t('products.category') }}</th><th>{{ t('catalogue.who') }}</th><th>{{ t('products.on_site') }}</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($products as $product)
                            @php($who = collect($assigned[$product->id] ?? [])->map(fn ($row) => $partners[$row->partner_id].($row->priced ? '' : ' ('.t('products.no_price').')')))
                            <tr>
                                <td><x-product-name :name="$product->name" :unit="$product->unit" :photo="$product->photoUrl()" size="size-10" /></td>
                                <td data-label="{{ t('products.category') }}">{{ $product->category->name }}</td>
                                <td data-label="{{ t('catalogue.who') }}">@if ($who->isEmpty())<span class="text-slate">{{ t('catalogue.nobody') }}</span>@else<span class="max-lg:text-right">{{ $who->join(', ') }}</span>@endif</td>
                                <td data-label="{{ t('products.on_site') }}"><x-active :on="$product->active" /></td>
                                <td class="lg:w-0 max-lg:justify-end! max-lg:pt-1!"><button type="button" data-open="product" data-mode="edit" data-action="{{ route('admin.products.save', $product->id) }}" data-fill="{{ json_encode([...$product->only('name', 'unit', 'category_id', 'active', 'per_order'), 'photo_url' => $product->photoUrl()]) }}" class="btn btn-2 btn-small">{{ t('change') }}</button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </main>
    <x-slot:dialogs>
        <x-dialog id="product" :title="t('products.add')" :edit="t('products.edit')" :action="route('admin.products.save')" :save="t('products.save')">
            <div class="grid grid-cols-[104px_minmax(0,1fr)] gap-4 lg:grid-cols-[132px_minmax(0,1fr)]">
                <label data-preview class="flex aspect-square items-center justify-center self-start rounded-box border-2 border-dashed border-slate bg-mist bg-cover bg-center font-semibold focus-within:outline-3 focus-within:outline-marigold">
                    <span>{{ t('products.photo') }}</span><input type="file" name="photo" accept="image/jpeg,image/png,image/webp" aria-label="{{ t('products.photo') }}" class="sr-only">
                </label>
                <div class="flex flex-col gap-3">
                    <x-field name="name" :label="t('products.name')" maxlength="100" />
                    <div class="grid gap-3 lg:grid-cols-2">
                        <x-field name="unit" :label="t('products.unit')" maxlength="50" />
                        <x-field name="category_id" :label="t('products.category')">
                            @foreach ($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach
                            <option value="">+ {{ t('products.new_category') }}</option>
                        </x-field>
                    </div>
                    <div data-new-category hidden><x-field name="new_category" :label="t('products.new_category_name')" maxlength="50" /></div>
                </div>
            </div>
            <x-error for="photo" />
            <div><x-switch name="per_order" :label="t('packets.tick')" /><p class="text-[14px] text-slate">{{ t('packets.tick_help') }}</p></div>
            <div data-only="edit" hidden><x-switch :label="t('catalogue.active')" /></div>
        </x-dialog>
    </x-slot:dialogs>
</x-panel>
