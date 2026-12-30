{{-- Who is logged in, and the way out. Shown on each panel's settings page. --}}
@php($user = auth()->user())
<section {{ $attributes->class('card flex max-w-[640px] flex-col gap-3 p-4') }}>
    <div><b class="text-[18px]">{{ $user->name }}</b><div class="text-slate">{{ phone_label($user->phone) }}</div></div>
    <button type="button" data-install hidden class="btn w-full">{{ t('install_button') }}</button>
    <form method="post" action="{{ route('logout') }}">
        @csrf
        <button class="btn btn-2 w-full">{{ t('logout') }}</button>
    </form>
</section>
