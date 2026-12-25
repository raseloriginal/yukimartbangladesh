{{-- Products still to be collected. --}}
@props(['goods', 'products'])
<div class="overflow-hidden rounded-box border border-marigold bg-marigold-light">
    @foreach ($goods as $g)
        <div class="flex items-center gap-3 border-t border-marigold px-3 py-2 first:border-t-0">
            <x-photo :product="$products[$g->id]" size="size-12" />
            <span class="min-w-0 flex-1"><b class="text-[17px]">{{ $products[$g->id]->name }}</b> {{ $products[$g->id]->unit }}<span class="block text-[14px]">{{ t('collect.got', ['n' => $g->collected()]) }}</span></span>
            <b class="text-[26px]">{{ t('count', ['n' => $g->remaining()]) }}</b>
        </div>
    @endforeach
</div>
