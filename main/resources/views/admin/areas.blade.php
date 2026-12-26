@php
    // Colour, pattern and name together tell whose area it is.
    $looks = ['#0F4C5C', '#14232A', '#1F5FBF', '#166B3F'];
    $look = $partners->mapWithKeys(fn ($p, $i) => [$p->id => $i % count($looks)]);
    $shapes = $partners->flatMap(fn ($p) => $p->areas->map(fn ($a) => [
        'id' => $a->id, 'name' => $a->name, 'boundary' => $a->boundary, 'partner_id' => $p->id, 'partner' => $p->name,
        'pattern' => $look[$p->id], 'color' => $looks[$look[$p->id]], 'url' => route('admin.areas.save', $a->id),
        'active' => $a->active, 'delete_url' => route('admin.areas.delete', $a->id),
    ]));
@endphp
<x-panel :title="t('areas.title')" :help="t('areas.help')" section="areas">
    @if ($partners->isEmpty())
        <main class="p-4 lg:px-8"><x-empty :title="t('areas.no_partners')" :help="t('areas.no_partners_help')"><a href="{{ route('admin.partners.new') }}" class="btn">{{ t('admin.new') }}</a></x-empty></main>
    @else
        <svg aria-hidden="true" width="0" height="0" class="absolute">
            <defs>
                <pattern id="area-0" width="8" height="8" patternUnits="userSpaceOnUse"><rect width="8" height="8" fill="#0F4C5C" fill-opacity=".4" /></pattern>
                <pattern id="area-1" width="12" height="12" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="12" height="12" fill="#fff" fill-opacity=".5" /><rect width="5" height="12" fill="#14232A" fill-opacity=".45" /></pattern>
                <pattern id="area-2" width="12" height="12" patternUnits="userSpaceOnUse"><rect width="12" height="12" fill="#fff" fill-opacity=".5" /><circle cx="6" cy="6" r="3" fill="#1F5FBF" fill-opacity=".6" /></pattern>
                <pattern id="area-3" width="12" height="12" patternUnits="userSpaceOnUse"><rect width="12" height="12" fill="#fff" fill-opacity=".5" /><path d="M0 6H12M6 0V12" stroke="#166B3F" stroke-opacity=".6" stroke-width="3" /></pattern>
            </defs>
        </svg>
        <main class="grid flex-1 content-start gap-4 lg:grid-cols-[minmax(0,1fr)_340px] lg:gap-5 lg:px-8 lg:py-4">
            <div data-draw="{{ $shapes->toJson() }}" data-tiles="{{ config('app.map_tile_url') }}" data-center="[24.3745,88.6042]" role="application" aria-label="{{ t('map.label') }}"
                class="z-0 h-[52dvh] cursor-crosshair scroll-mt-2 border-y border-line bg-[#e2eae7] lg:h-[calc(100dvh-130px)] lg:rounded-box lg:border"></div>
            <div class="flex flex-col gap-6 px-4 pb-4 lg:card lg:p-5">
                <div class="flex flex-col gap-2.5">
                    @if (config('app.map_search_url'))
                        <form data-find-place="{{ config('app.map_search_url') }}" role="search" class="flex items-end gap-2">
                            <label class="flex min-w-0 flex-1 flex-col gap-1"><span class="label">{{ t('areas.find') }}</span><input name="place" type="search" maxlength="100" autocomplete="off" placeholder="{{ t('areas.find_example') }}" class="input"></label>
                            <button class="btn btn-icon" aria-label="{{ t('search') }}"><x-icon name="search" /></button>
                        </form>
                    @endif
                    <ul data-found class="empty:hidden"></ul>
                    <p data-find-note role="status" class="font-semibold empty:hidden"></p>
                    <button type="button" data-here class="btn btn-2"><x-icon name="locate" />{{ t('areas.here') }}</button>
                    <button type="button" data-check data-label="{{ t('areas.check') }}" aria-pressed="false" class="btn btn-2"><x-icon name="eye" /><span>{{ t('areas.check') }}</span></button>
                    <p data-check-answer role="status" class="font-semibold empty:hidden"></p>
                </div>
                <form id="area" data-ajax data-new="{{ route('admin.areas.save') }}" method="post" action="{{ route('admin.areas.save') }}" class="flex flex-col gap-3.5" novalidate>
                    <h2 class="text-[20px]"><span data-only="new">{{ t('areas.new') }}</span><span data-only="edit" hidden>{{ t('areas.edit') }}</span></h2>
                    <p>{{ t('areas.how') }}</p>
                    <div role="group" aria-labelledby="circle-label" class="flex flex-col gap-1">
                        <span id="circle-label" class="label">{{ t('areas.circle') }}</span>
                        <div class="grid grid-cols-3 gap-2">@foreach ([1, 2, 3] as $km)<button type="button" data-circle="{{ $km }}" class="btn btn-2 px-2">{{ t('areas.km', ['n' => $km]) }}</button>@endforeach</div>
                    </div>
                    <div class="grid grid-cols-2 gap-2"><button type="button" data-undo disabled class="btn btn-2 px-2">{{ t('areas.undo') }}</button><button type="button" data-drop disabled class="btn btn-2 px-2">{{ t('areas.drop') }}</button></div>
                    <p data-size class="font-semibold empty:hidden"></p>
                    <x-error for="boundary" />
                    <x-field name="name" :label="t('areas.name')" maxlength="60" />
                    <x-field name="partner_id" :label="t('areas.partner')">
                        <option value="">{{ t('areas.pick') }}</option>
                        @foreach ($partners as $partner)<option value="{{ $partner->id }}" @selected($partner->id === $for)>{{ $partner->name }}{{ $partner->active ? '' : ' ('.t('off').')' }}</option>@endforeach
                    </x-field>
                    <input type="hidden" name="active" value="0">
                    <div data-only="edit" hidden><x-switch :label="t('areas.active')" /><p>{{ t('areas.off_help') }}</p></div>
                    <x-error />
                    <button class="btn">{{ t('areas.save') }}</button>
                    <button type="button" data-new-area data-only="edit" hidden class="min-h-11 font-semibold text-pond underline">{{ t('areas.draw_new') }}</button>
                    <button type="button" data-open="delete-area" data-only="edit" hidden class="btn btn-danger">{{ t('areas.delete') }}</button>
                </form>
                <section>
                    <h2 class="pb-2">{{ t('areas.whose') }}</h2>
                    @foreach ($partners as $partner)
                        <div class="flex gap-3 border-t border-line py-2.5">
                            <svg aria-hidden="true" width="26" height="26" class="mt-0.5 flex-none"><rect x="1.5" y="1.5" width="23" height="23" rx="5" fill="url(#area-{{ $look[$partner->id] }})" stroke="{{ $looks[$look[$partner->id]] }}" stroke-width="3" /></svg>
                            <div class="min-w-0 flex-1"><b>{{ $partner->name }}</b>
                                @forelse ($partner->areas as $area)
                                    <div class="flex items-center justify-between gap-3"><span>{{ $area->name }}@unless ($area->active) <x-chip tone="off" icon="lock">{{ t('off') }}</x-chip>@endunless</span><button type="button" data-area="{{ $area->id }}" aria-label="{{ $area->name }}: {{ t('change') }}" class="min-h-11 flex-none px-2 font-semibold text-pond underline">{{ t('change') }}</button></div>
                                    @if ($area->delivery_cost === null)<p class="flex gap-2 rounded-box border border-marigold bg-marigold-light px-2.5 py-1.5 text-[15px] font-semibold"><x-icon name="alert" class="mt-0.5" />{{ t('areas.no_cost') }}</p>@endif
                                @empty
                                    <div class="text-slate">{{ t('areas.none') }}</div>
                                @endforelse
                            </div>
                        </div>
                    @endforeach
                </section>
            </div>
        </main>
        <x-slot:dialogs>
            <x-dialog id="delete-area" :title="t('areas.delete')" action="/" :save="t('areas.delete_yes')" danger><b data-text="ask" class="text-[18px]"></b><p>{{ t('areas.delete_help') }}</p></x-dialog>
        </x-slot:dialogs>
    @endif
</x-panel>
