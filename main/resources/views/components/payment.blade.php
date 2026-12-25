@props(['order'])
@php
    $state = $order->paymentState();
    [$tone, $icon] = ['paid' => ['good', 'check-circle'], 'partial' => ['part', 'half'], 'unpaid' => ['new', 'alert']][$state] ?? [null, null];
@endphp
@if ($state)<x-chip :$tone :$icon>{{ t('payment.'.$state, ['due' => taka((int) $order->order_due)]) }}</x-chip>@endif
