@if ($bare ?? false)
    <x-base :title="t('later.title')">
        <main class="mx-auto flex max-w-[430px] flex-col gap-6 px-5 pt-[72px]">
            <div class="text-[44px] leading-[1.2] font-extrabold text-pond">{{ t('app') }}</div>
            <h1>{{ auth()->user()->name }}</h1>
            <p>{{ t('later.panel') }}</p>
            <form method="post" action="{{ route('logout') }}">@csrf<button class="btn btn-2">{{ t('logout') }}</button></form>
        </main>
    </x-base>
@else
    <x-panel :title="t('nav.'.$section)" :$section>
        <main class="p-4 lg:px-8 lg:py-5"><x-empty :title="t('later.title')" :help="t('later.'.$section)" /></main>
    </x-panel>
@endif
