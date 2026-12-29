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
            <div data-draw="{{ $shapes->toJson() }}" data-tiles="{{ config('app.map_tile_url') }}" data-center="[24.3745,88.6042]" data-hub="{{ json_encode($center ? [(float) $center->lat, (float) $center->lng] : null) }}" role="application" aria-label="{{ t('map.label') }}"
                class="z-0 h-[55dvh] scroll-mt-2 border-y border-line bg-[#e2eae7] lg:h-[calc(100dvh-130px)] lg:rounded-box lg:border"></div>
            <div class="flex flex-col gap-6 px-4 pb-4 lg:card lg:p-5">
                <div class="flex flex-col gap-2.5">
                    <div data-idle class="flex flex-col gap-2">
                        @unless ($center)<p class="flex gap-2 rounded-box border border-marigold bg-marigold-light px-3 py-2 font-semibold"><x-icon name="alert" class="mt-0.5" />{{ t('areas.center_first') }}</p>@endunless
                        <button type="button" data-set-center @class(['btn', 'btn-2' => $center])><x-icon name="locate" />{{ t($center ? 'areas.center_change' : 'areas.center_set') }}</button>
                        <button type="button" data-draw-new class="btn"><x-icon name="plus" width="3" />{{ t('areas.draw') }}</button>
                        <button type="button" data-draw-rect class="btn btn-2"><x-icon name="box" />{{ t('areas.rect') }}</button>
                        <p class="text-[14px] text-slate">{{ t('areas.idle') }}</p>
                    </div>
                    <form data-center-tools data-ajax method="post" action="{{ route('admin.center.save') }}" hidden class="flex flex-col gap-2">
                        <h2 class="text-[20px]">{{ t('areas.center') }}</h2>
                        <p role="status" class="font-semibold">{{ t('areas.center_tap') }}</p>
                        <input type="hidden" name="lat"><input type="hidden" name="lng">
                        <x-error />
                        <div class="grid grid-cols-2 gap-2">
                            <button type="button" data-center-cancel class="btn btn-2">{{ t('areas.cancel') }}</button>
                            <button data-center-save disabled class="btn"><x-icon name="check" width="3" />{{ t('areas.center_keep') }}</button>
                        </div>
                    </form>
                    <div data-tools hidden class="flex flex-col gap-2">
                        <h2 class="text-[20px]"><span data-only="new">{{ t('areas.new') }}</span><span data-only="edit" hidden>{{ t('areas.edit') }}</span></h2>
                        <p data-hint role="status" class="font-semibold"></p>
                        <div class="grid grid-cols-2 gap-2">
                            <button type="button" data-cancel class="btn btn-2">{{ t('areas.cancel') }}</button>
                            <button type="button" data-done disabled class="btn"><x-icon name="check" width="3" />{{ t('areas.done') }}</button>
                        </div>
                        <div class="grid grid-cols-3 gap-2">
                            <button type="button" data-undo disabled class="btn btn-2 btn-small px-1 whitespace-normal">{{ t('areas.undo') }}</button>
                            <button type="button" data-drop disabled class="btn btn-2 btn-small px-1 whitespace-normal">{{ t('areas.drop') }}</button>
                            <button type="button" data-clear disabled class="btn btn-2 btn-small px-1 whitespace-normal">{{ t('areas.clear') }}</button>
                        </div>
                        <p data-size class="font-semibold empty:hidden"></p>
                        <p data-problem role="alert" hidden class="flex gap-2 rounded-box bg-red-light px-3 py-2 font-semibold text-red"><x-icon name="alert" class="mt-0.5" /><span data-message></span></p>
                        <p class="text-[14px] text-slate">{{ t('areas.how') }}</p>
                    </div>
                    <div role="group" aria-labelledby="circle-label" class="flex flex-col gap-1">
                        <span id="circle-label" class="label">{{ t('areas.circle') }}</span>
                        <div class="grid grid-cols-3 gap-2">@foreach ([1, 2, 3] as $km)<button type="button" data-circle="{{ $km }}" class="btn btn-2 btn-small px-1">{{ t('areas.km', ['n' => $km]) }}</button>@endforeach</div>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <button type="button" data-here class="btn btn-2 btn-small px-1 whitespace-normal"><x-icon name="locate" />{{ t('areas.here') }}</button>
                        <button type="button" data-check data-label="{{ t('areas.check') }}" aria-pressed="false" class="btn btn-2 btn-small px-1 whitespace-normal aria-pressed:bg-pond aria-pressed:text-white"><x-icon name="eye" /><span>{{ t('areas.check') }}</span></button>
                    </div>
                    <p data-find-note role="status" class="font-semibold empty:hidden"></p>
                    <p data-check-answer role="status" class="font-semibold empty:hidden"></p>
                </div>
                <section>
                    <h2 class="pb-2">{{ t('areas.whose') }}</h2>
                    @foreach ($partners as $partner)
                        <div class="flex gap-3 border-t border-line py-2.5">
                            <svg aria-hidden="true" width="26" height="26" class="mt-0.5 flex-none"><rect x="1.5" y="1.5" width="23" height="23" rx="5" fill="url(#area-{{ $look[$partner->id] }})" stroke="{{ $looks[$look[$partner->id]] }}" stroke-width="3" /></svg>
                            <div class="min-w-0 flex-1"><b>{{ $partner->name }}</b>
                                @forelse ($partner->areas as $area)
                                    <div class="flex items-center justify-between gap-3"><span>{{ $area->name }}<span data-far="{{ $area->id }}" class="block text-[14px] text-slate empty:hidden"></span>@unless ($area->active) <x-chip tone="off" icon="lock">{{ t('off') }}</x-chip>@endunless</span><button type="button" data-area="{{ $area->id }}" aria-label="{{ $area->name }}: {{ t('change') }}" class="min-h-11 flex-none px-2 font-semibold text-pond underline">{{ t('change') }}</button></div>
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
            <x-dialog id="area-save" :title="t('areas.new')" :edit="t('areas.edit')">
                <form id="area" data-ajax data-new="{{ route('admin.areas.save') }}" method="post" action="{{ route('admin.areas.save') }}" class="flex flex-col gap-3.5" novalidate>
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
                    <button type="button" data-open="delete-area" data-only="edit" hidden class="btn btn-danger">{{ t('areas.delete') }}</button>
                </form>
            </x-dialog>
            <x-dialog id="delete-area" :title="t('areas.delete')" action="/" :save="t('areas.delete_yes')" danger><b data-text="ask" class="text-[18px]"></b><p>{{ t('areas.delete_help') }}</p></x-dialog>
        </x-slot:dialogs>
    @endif
</x-panel>
