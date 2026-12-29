{{-- A new password is shown here once. --}}
<x-dialog id="login-details" :title="t('password.ready')" stay>
    <div class="flex flex-col gap-4">
        <p class="flex gap-2 rounded-box bg-marigold-light px-4 py-3 font-semibold"><x-icon name="alert" class="mt-0.5" />{{ t('password.once') }}</p>
        <b data-login="name" class="text-[20px]"></b>
        <div class="card rows">
            @foreach (['url' => 'link', 'phone' => 'phone', 'password' => 'password'] as $field => $label)
                <div data-copy-row class="flex flex-wrap items-center justify-between gap-x-4 px-4 py-2.5">
                    <span class="text-slate">{{ t('password.'.$label) }}</span>
                    <b data-login="{{ $field }}" @class(['break-all', 'text-[24px]' => $field === 'password'])></b>
                </div>
            @endforeach
        </div>
        <p data-copied role="status" class="font-semibold empty:hidden"></p>
        <div class="flex flex-wrap justify-end gap-3">
            <button type="button" data-close class="btn btn-2">{{ t('password.done') }}</button>
            <button type="button" data-copy class="btn">{{ t('password.copy') }}</button>
        </div>
    </div>
</x-dialog>
<x-dialog id="new-password" :title="t('password.new')" action="/" :save="t('password.yes')">
    <div><b data-text="ask" class="text-[18px]"></b><p>{{ t('password.ask_help') }}</p></div>
</x-dialog>
