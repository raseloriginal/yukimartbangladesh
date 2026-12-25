@props(['areas'])
<x-field name="name" :label="t('add_order.name')" maxlength="100" />
<x-field name="area_id" :label="t('orders.area')">
    <option value="">{{ t('add_order.pick_area') }}</option>
    @foreach ($areas as $area)<option value="{{ $area->id }}" data-cost="{{ $area->delivery_cost }}">{{ $area->name }}</option>@endforeach
</x-field>
<x-field name="address" :label="t('orders.address')" maxlength="300" />
<x-field name="landmark" :label="t('orders.landmark')" maxlength="300" />
