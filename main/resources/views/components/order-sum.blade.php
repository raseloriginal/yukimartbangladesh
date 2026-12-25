{{-- Ordered = delivered + returned + still out. A coupon lost at the door is its own line, so the sum is exact. --}}
@props(['totals'])
<div class="card">
    <x-total-row :label="t('sum.ordered', ['n' => $totals->orders])">{{ taka($totals->ordered) }}</x-total-row>
    @if ($totals->lostDiscount)<x-total-row :label="t('sum.lost_discount')">{{ taka($totals->lostDiscount) }}</x-total-row>@endif
    <x-total-row :label="t('sum.returned')">{{ taka($totals->returned) }}</x-total-row>
    <x-total-row :label="t('sum.out')">{{ taka($totals->outForDelivery) }}</x-total-row>
    <x-total-row :label="t('sum.arrived')">{{ taka($totals->delivered) }}</x-total-row>
</div>
