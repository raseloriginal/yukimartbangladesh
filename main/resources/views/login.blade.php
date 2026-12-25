<x-base :title="t('login.panels.'.$panel)">
<main class="mx-auto flex min-h-dvh w-full max-w-[430px] flex-col gap-12 px-5 pt-[72px] pb-6 lg:justify-center lg:pt-6">
    <x-logo class="h-13 self-start" />
    <form method="post" action="{{ route('login.check', $panel) }}" class="flex flex-col gap-5">
        @csrf
        <div><h1 class="text-[26px]">{{ t('login.panels.'.$panel) }}</h1><p>{{ t('login.title') }}</p></div>
        @php($problem = session('error') ?? $errors->first())
        @if ($problem)<div role="alert" class="flex gap-2 font-semibold text-red"><x-icon name="alert" class="mt-0.5" /><span>{{ $problem }}</span></div>@endif
        <label class="flex flex-col gap-1.5">
            <span class="text-[17px] font-bold">{{ t('login.phone') }}</span>
            <input name="phone" value="{{ old('phone') }}" inputmode="tel" autocomplete="username" autofocus @class(['h-14 rounded-box border-2 bg-white px-4 text-[20px] font-semibold', 'border-red' => $problem, 'border-pond' => ! $problem])>
        </label>
        <label class="flex flex-col gap-1.5">
            <span class="text-[17px] font-bold">{{ t('login.password') }}</span>
            <span @class(['flex h-14 items-center rounded-box border-2 bg-white pr-1 pl-4 focus-within:outline-3 focus-within:outline-offset-2 focus-within:outline-marigold', 'border-red' => $problem, 'border-pond' => ! $problem])>
                <input name="password" type="password" autocomplete="current-password" class="h-12 min-w-0 flex-1 text-[20px] font-semibold outline-none">
                <button type="button" data-eye aria-label="{{ t('show_password') }}" class="flex size-12 items-center justify-center text-slate aria-pressed:text-pond"><x-icon name="eye" size="24" /></button>
            </span>
        </label>
        <button class="btn min-h-15 text-[20px]">{{ t('login.go') }}</button>
        <p>{{ t('login.forgot') }}</p>
    </form>
</main>
</x-base>
