<x-panel :title="t('admin.new')" section="partners" :back="route('admin.partners')">
    <main class="flex flex-1 flex-col">
        <form data-before-login data-ajax method="post" action="{{ route('admin.partners.add') }}" class="flex flex-1 flex-col" novalidate>
            <div class="flex max-w-[640px] flex-1 flex-col gap-6 p-4 lg:px-8 lg:py-4">
                <section class="flex flex-col gap-3">
                    <h2>{{ t('admin.business') }}</h2>
                    <x-field name="name" :label="t('admin.name')" maxlength="100" />
                    <x-field name="owner_name" :label="t('admin.owner_name')" maxlength="100" />
                    <label class="flex flex-col gap-1">
                        <span class="label">{{ t('admin.link') }}</span>
                        <span class="input flex items-center px-0! has-aria-invalid:border-2 has-aria-invalid:border-red focus-within:outline-3 focus-within:outline-offset-2 focus-within:outline-marigold">
                            <span class="flex-none pl-3.5 text-slate">{{ preg_replace('#^https?://#', '', rtrim(config('app.url'), '/')) }}/</span>
                            <input name="slug" autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="40" class="h-full min-w-0 flex-1 pr-3 outline-none">
                        </span>
                        <x-error for="slug" />
                    </label>
                    <p class="text-slate">{{ t('admin.link_help') }}</p>
                </section>
                <section class="flex flex-col gap-3">
                    <h2>{{ t('admin.login') }}</h2>
                    <x-field name="phone" :label="t('password.phone')" inputmode="tel" />
                    <p class="text-slate">{{ t('admin.login_help') }}</p>
                </section>
                <x-error />
            </div>
            <x-footer><a href="{{ route('admin.partners') }}" class="btn btn-2">{{ t('close') }}</a><button class="btn">{{ t('admin.add') }}</button></x-footer>
        </form>
        {{-- The password is shown once, on this same page. --}}
        <div id="login-details" hidden class="flex max-w-[640px] flex-col gap-5 p-4 lg:px-8 lg:py-4">
            <h2 data-login="done" class="text-[22px]"></h2>
            <x-notice :title="t('password.ready')"><p>{{ t('password.once') }}</p></x-notice>
            <section class="flex flex-col gap-2.5">
                <h2 data-login="send_to"></h2>
                <div class="card rows">
                    @foreach (['shop' => 'shop', 'url' => 'link', 'phone' => 'phone', 'password' => 'password'] as $field => $label)
                        <div data-copy-row class="flex gap-x-3 px-4 py-2.5 max-lg:flex-col"><span class="w-[120px] flex-none text-slate">{{ t('password.'.$label) }}</span><b data-login="{{ $field }}" @class(['min-w-0 break-all', 'text-[24px] leading-tight' => $field === 'password'])></b></div>
                    @endforeach
                </div>
            </section>
            <p data-copied role="status" class="font-semibold empty:hidden"></p>
            <div class="flex flex-wrap gap-3"><button type="button" data-copy class="btn">{{ t('password.copy') }}</button><a data-areas-link href="{{ route('admin.areas') }}" class="btn btn-2">{{ t('admin.give_area') }}</a></div>
        </div>
    </main>
</x-panel>
