@props(['code'])
<x-base :title="t('http.'.$code)[0]">
    <main class="mx-auto flex max-w-[430px] flex-col gap-4 px-5 pt-[72px]">
        <x-logo class="h-13 self-start" />
        <h1>{{ t('http.'.$code)[0] }}</h1>
        <p>{{ t('http.'.$code)[1] }}</p>
        <p><a href="/" class="btn">{{ t('http.home') }}</a></p>
    </main>
</x-base>
