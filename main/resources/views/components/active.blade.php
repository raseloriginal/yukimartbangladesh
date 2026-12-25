@props(['on'])
<x-chip :tone="$on ? 'good' : 'off'" :icon="$on ? 'check-circle' : 'close'">{{ t($on ? 'on' : 'off') }}</x-chip>
