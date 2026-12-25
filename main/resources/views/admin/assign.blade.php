<x-panel :title="t('assign.title')" section="catalogue" page="admin.assign" :help="t('assign.help')">
    <main class="flex max-w-[860px] flex-col gap-5 p-4 lg:px-8 lg:py-4">
        @if ($partners->isEmpty())
            <x-empty :title="t('areas.no_partners')" :help="t('assign.no_partners_help')"><a href="{{ route('admin.partners.new') }}" class="btn">{{ t('admin.new') }}</a></x-empty>
        @elseif ($groups->isEmpty())
            <x-empty :title="t('catalogue.empty')" :help="t('catalogue.empty_help')"><a href="{{ route('admin.products') }}" class="btn">{{ t('products.title') }}</a></x-empty>
        @else
            <label class="flex flex-col gap-1.5"><span class="text-[18px] font-bold">{{ t('assign.which') }}</span>
                <select data-pick-partner class="input h-14 text-[18px] font-semibold">
                    @unless ($partner)<option value="">{{ t('areas.pick') }}</option>@endunless
                    @foreach ($partners as $one)<option value="{{ route('admin.assign', $one->id) }}" @selected($one->id === $partner?->id)>{{ $one->name }}{{ $one->active ? '' : ' ('.t('off').')' }}</option>@endforeach
                </select></label>
            @if ($partner)
                <form id="assign" data-ajax data-assign method="post" action="{{ route('admin.assign.save', $partner->id) }}" class="flex flex-col gap-4">
                    <label class="flex flex-col gap-1"><span class="label">{{ t('prices.search') }}</span><input type="search" data-search autocomplete="off" class="input"></label>
                    <label class="flex min-h-12 items-center gap-3 text-[18px]"><input type="checkbox" data-all class="size-6 flex-none accent-pond"><b>{{ t('assign.all') }}</b></label>
                    @foreach ($groups as $items)
                        <section data-group class="card rows">
                            <label class="flex min-h-13 items-center gap-3 bg-pond-light px-4"><input type="checkbox" data-group-all class="size-6 flex-none accent-pond"><b>{{ $items[0]->category->name }}</b></label>
                            @foreach ($items as $item)
                                <label data-item="{{ $item->name }}" class="flex min-h-14 items-center gap-3 px-4 py-1.5 [&[hidden]]:hidden">
                                    <input type="checkbox" name="products[]" value="{{ $item->id }}" @checked($has->has($item->id)) class="size-6 flex-none accent-pond">
                                    <x-product-name :name="$item->name" :unit="$item->unit" :photo="$item->photoUrl()" size="size-10" />
                                    @if (! $item->active)<x-chip tone="off" icon="close" class="ml-auto">{{ t('off') }}</x-chip>@elseif ($has->has($item->id) && ! $has[$item->id]->priced)<span class="ml-auto text-right text-[14px] text-slate">{{ t('products.no_price') }}</span>@endif
                                </label>
                            @endforeach
                        </section>
                    @endforeach
                    <p>{{ t('assign.note') }}</p>
                    <x-error />
                </form>
            @endif
        @endif
    </main>
    @if ($partner && $groups->isNotEmpty())
        <x-slot:footer><x-footer><b data-count class="flex-1"></b><button form="assign" class="btn">{{ t('assign.save') }}</button></x-footer></x-slot:footer>
    @endif
</x-panel>
