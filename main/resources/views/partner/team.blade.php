<x-panel :title="t('team.title')" section="settings" page="team">
    <x-slot:action><button type="button" data-open="person" data-action="{{ route('team.add') }}" class="btn">{{ t('team.add') }}</button></x-slot:action>
    <main class="flex flex-col gap-6 p-4 lg:px-8 lg:py-4">
        @foreach (['delivery_men' => $deliveryMen, 'staff' => $staff] as $group => $people)
            <section class="flex flex-col gap-2.5">
                <h2>{{ t('team.'.$group) }}</h2>
                @if ($people->isEmpty())
                    <p class="card px-4 py-3">{{ t('team.no_'.$group) }}</p>
                @else
                    <div class="card -mx-4 max-lg:rounded-none max-lg:border-x-0 lg:mx-0">
                        <table class="table stack lg:table-fixed">
                            <thead><tr><th>{{ t('team.name') }}</th><th @class(['num' => $group === 'delivery_men'])>{{ t($group === 'staff' ? 'team.sees' : 'team.short') }}</th><th>{{ t('team.login') }}</th><th class="w-[400px]"></th></tr></thead>
                            <tbody>
                                @foreach ($people as $person)
                                    <tr>
                                        <td class="py-2!"><div><b>{{ $person->name }}</b><div class="text-[14px] text-slate">{{ phone_label($person->phone) }}</div></div></td>
                                        @if ($group === 'staff')<td data-label="{{ t('team.sees') }}">{{ t('team.staff_sees') }}</td>@else<td class="num text-[17px] font-bold" data-label="{{ t('team.short') }}">{{ taka((int) $person->short) }}</td>@endif
                                        <td data-label="{{ t('team.login') }}"><x-active :on="$person->active" /></td>
                                        <td class="num max-lg:pt-1.5!"><span class="inline-flex flex-wrap justify-end gap-2 max-lg:ml-auto">@if ($group !== 'staff' && (int) $person->short > 0)<button type="button" data-open="received-{{ $person->id }}" class="btn btn-small">{{ t('team.receive') }}</button>@endif<x-new-password-button :user="$person" /><button type="button" data-open="edit-person" data-action="{{ route('team.update', $person->id) }}" data-fill="{{ json_encode($person->only('name', 'active')) }}" class="btn btn-2 btn-small">{{ t('change') }}</button></span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                <p class="text-slate">{{ t($group === 'staff' ? 'team.staff_help' : 'team.short_help') }}</p>
            </section>
        @endforeach
    </main>
    <x-slot:dialogs>
        <x-dialog id="person" :title="t('team.add')" :action="route('team.add')" :save="t('team.save')">
            <x-field name="role" :label="t('team.role')"><option value="delivery_man">{{ t('team.delivery_men') }}</option><option value="staff">{{ t('team.staff') }}</option></x-field>
            <x-field name="name" :label="t('team.name')" maxlength="100" />
            <x-field name="phone" :label="t('add_order.phone')" inputmode="tel" />
        </x-dialog>
        <x-dialog id="edit-person" :title="t('team.edit')" action="/">
            <x-field name="name" :label="t('team.name')" maxlength="100" />
            <x-switch :label="t('team.active')" />
        </x-dialog>
        @foreach ($deliveryMen->filter(fn ($m) => (int) $m->short > 0) as $man)
            <x-amount-dialog id="received-{{ $man->id }}" :title="t('team.receive_from', ['name' => $man->name])" :action="route('team.received', $man->id)" :max="(int) $man->short"
                :label="t('team.short')" :over="t('errors.over_short', ['due' => taka((int) $man->short)])" :left="t('dues.left')" :save="t('dues.save')" done="received" />
        @endforeach
        <x-login-details />
    </x-slot:dialogs>
</x-panel>
