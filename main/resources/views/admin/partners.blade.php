<x-panel :title="t('admin.title')" :help="t('admin.count', ['n' => $partners->count()])" section="partners">
    <x-slot:action><a href="{{ route('admin.partners.new') }}" class="btn"><x-icon name="plus" />{{ t('admin.new') }}</a></x-slot:action>
    <main class="p-4 lg:px-8 lg:py-4">
        @if ($partners->isEmpty())
            <x-empty :title="t('admin.empty')" :help="t('admin.empty_help')" />
        @else
            <div class="card -mx-4 max-lg:rounded-none max-lg:border-x-0 lg:mx-0">
                <table class="table stack">
                    <thead><tr>@foreach (['partner', 'owner'] as $head)<th>{{ t('admin.'.$head) }}</th>@endforeach<th>{{ t('areas.title') }}</th><th>{{ t('products.title') }}</th><th>{{ t('admin.since') }}</th><th>{{ t('admin.state') }}</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($partners as $partner)
                            @php($waiting = $partner->active && $partner->areas->isEmpty())
                            <tr @class(['bg-marigold-light' => $waiting])>
                                <td class="py-2!"><div><b class="text-[17px]">{{ $partner->name }}</b><div class="text-[14px] text-slate">{{ phone_label($partner->phone) }}</div></div></td>
                                <td data-label="{{ t('admin.owner') }}">{{ $partner->owner_name }}</td>
                                <td data-label="{{ t('areas.title') }}">@if ($waiting)<a href="{{ route('admin.areas', ['partner' => $partner->id]) }}" class="btn btn-2 btn-small">{{ t('admin.give_area') }}</a>@else{{ $partner->areas->pluck('name')->implode(', ') ?: t('none') }}@endif</td>
                                <td data-label="{{ t('products.title') }}"><a href="{{ route('admin.assign', $partner->id) }}" class="btn btn-2 btn-small">{{ isset($products[$partner->id]) ? t('assign.n', ['n' => $products[$partner->id]]) : t('assign.give') }}</a></td>
                                <td class="lg:whitespace-nowrap" data-label="{{ t('admin.since') }}">{{ day_label($partner->created_at) }}</td>
                                <td data-label="{{ t('admin.state') }}">@if ($waiting)<x-chip tone="new" icon="alert">{{ t('admin.no_area') }}</x-chip>@else<x-active :on="$partner->active" />@endif</td>
                                <td class="num max-lg:pt-1.5!"><span class="inline-flex flex-wrap justify-end gap-2 max-lg:ml-auto">@if ($partner->owner)<x-new-password-button :user="$partner->owner" route="admin.new-password" />@endif<button type="button" data-open="edit-partner" data-action="{{ route('admin.partners.update', $partner->id) }}" data-fill="{{ json_encode($partner->only('name', 'owner_name', 'active')) }}" class="btn btn-2 btn-small">{{ t('change') }}</button></span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </main>
    <x-slot:dialogs>
        <x-dialog id="edit-partner" :title="t('admin.edit')" action="/">
            <x-field name="name" :label="t('admin.name')" maxlength="100" />
            <x-field name="owner_name" :label="t('admin.owner_name')" maxlength="100" />
            <x-switch :label="t('admin.active')" />
            <p>{{ t('admin.off_help') }}</p>
        </x-dialog>
        <x-login-details />
    </x-slot:dialogs>
</x-panel>
