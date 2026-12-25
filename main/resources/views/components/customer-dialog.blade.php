@props(['areas', 'stay' => false])
<x-dialog id="customer" :title="t('customers.edit')" action="/">
    @if ($stay)<input type="hidden" name="stay" value="1">@endif
    <x-customer-fields :$areas />
    <p class="text-slate">{{ t('customers.pin_help') }}</p>
</x-dialog>
