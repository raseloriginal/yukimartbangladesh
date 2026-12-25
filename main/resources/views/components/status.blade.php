@props(['status'])
@php
    [$tone, $icon] = [
        'new' => ['new', 'bell'], 'confirmed' => ['soft', 'check'], 'dispatched' => ['soft', 'box'], 'out_for_delivery' => ['solid', 'arrow'],
        'delivered' => ['good', 'check-circle'], 'partially_delivered' => ['good', 'half'], 'cancelled' => ['bad', 'close'],
    ][$status];
@endphp
<x-chip :$tone :$icon>{{ t('status.'.$status) }}</x-chip>
