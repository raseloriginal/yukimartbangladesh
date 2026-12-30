{{-- The settings page of the panels that have nothing else to set. --}}
@php($role = auth()->user()->role)
@if ($role === 'supplier')
    <x-supplier-page :title="t('nav.settings')" page="settings"><x-account /></x-supplier-page>
@elseif ($role === 'delivery_man')
    <x-trip-page :title="t('nav.settings')" :back="route('trips.mine')"><x-account /></x-trip-page>
@else
    <x-panel :title="t('nav.settings')" section="settings"><main class="p-4 lg:px-8 lg:py-4"><x-account /></main></x-panel>
@endif
