<x-panel :title="t('requests.title')" section="requests" :help="t('requests.help')" live>
    <main class="flex flex-col gap-4 p-4 lg:px-8 lg:py-4">
        @forelse ($requests as $request)
            <article data-key="request-{{ $request->id }}" data-newest="{{ $request->number }}" class="card flex flex-col gap-3 px-4 py-3.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2>{{ t('shop.order', ['n' => $request->number]) }}</h2>
                    @if ($request->status === 'waiting')<x-chip tone="new" icon="bell">{{ t('requests.waiting') }}</x-chip>@elseif ($request->status === 'given')<x-chip tone="good" icon="check-circle">{{ t('requests.given') }}</x-chip>@else<x-status status="cancelled" />@endif
                </div>
                <div class="grid gap-3 lg:grid-cols-2 lg:gap-8">
                    <div><b>{{ $request->name }}</b>, <a href="tel:{{ $request->phone }}" class="font-semibold text-blue underline">{{ phone_label($request->phone) }}</a>
                        <p><b>{{ $request->area_name }}</b>, {{ $request->address }}</p><p>{{ $request->landmark }}</p>
                        @if ($request->lat)<a href="https://www.google.com/maps?q={{ $request->lat }},{{ $request->lng }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center gap-1.5 font-semibold text-blue underline"><x-icon name="locate" />{{ t('requests.map') }}</a>@endif
                        <p class="text-[14px] text-slate">{{ day_label($request->created_at) }}, {{ clock($request->created_at) }}</p></div>
                    <div>@foreach ($request->items as $item)<div class="flex justify-between gap-3"><span>{{ $item['name'] }} {{ $item['unit'] }}, {{ t('count', ['n' => $item['quantity']]) }}</span><span>{{ taka($item['price'] * $item['quantity']) }}</span></div>@endforeach
                        <div class="mt-1 flex justify-between gap-3 border-t border-line pt-1"><b>{{ t('requests.about') }}</b><b>{{ taka($request->total) }}</b></div></div>
                </div>
                @if ($request->status === 'waiting')
                    <div class="flex flex-wrap justify-end gap-3">
                        <button type="button" data-open="cancel-request" data-action="{{ route('admin.requests.cancel', $request->id) }}" data-fill="{{ json_encode(['ask' => t('requests.cancel_ask', ['n' => $request->number])]) }}" class="btn btn-2">{{ t('requests.cancel') }}</button>
                        <button type="button" data-open="give-request" data-action="{{ route('admin.requests.give', $request->id) }}" data-fill="{{ json_encode(['where' => $request->area_name.', '.$request->address]) }}" class="btn">{{ t('requests.give') }}</button>
                    </div>
                @endif
            </article>
        @empty
            <x-empty :title="t('requests.empty')" :help="t('requests.empty_help')" />
        @endforelse
        <x-pager :pages="$requests" />
    </main>
    <x-slot:dialogs>
        <x-dialog id="give-request" :title="t('requests.give')" action="/" :save="t('requests.give_yes')">
            <p>{{ t('shop.address') }}: <b data-text="where"></b></p>
            <x-field name="area_id" :label="t('requests.which')"><option value="">{{ t('areas.pick') }}</option>@foreach ($areas as $area)<option value="{{ $area->id }}">{{ $partners[$area->partner_id] }}, {{ $area->name }}</option>@endforeach</x-field>
            <p>{{ t('requests.give_help') }}</p>
        </x-dialog>
        <x-dialog id="cancel-request" :title="t('requests.cancel')" action="/" :save="t('requests.cancel_yes')" danger><b data-text="ask" class="text-[18px]"></b></x-dialog>
    </x-slot:dialogs>
</x-panel>
