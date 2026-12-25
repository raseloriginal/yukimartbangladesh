@php($user = auth()->user())
<x-supplier-page :title="$user->name" :help="t('supplier.with', ['name' => $user->partner->name])" page="home">
    <section class="overflow-hidden rounded-[14px] border-2 border-ink bg-white text-center">
        <h2 class="pt-4">{{ t($owed->total < 0 ? 'supplier.advance' : 'supplier.total') }}</h2>
        <div class="px-2 pb-3 text-[60px] leading-tight font-extrabold max-[360px]:text-[48px]">{{ taka(abs($owed->total)) }}</div>
        @if ($owed->total < 0)
            <p class="border-t border-line px-4 py-2.5">{{ t('supplier.advance_help') }}</p>
        @else
            <div class="grid grid-cols-2 border-t border-line">
                @foreach (['old', 'today'] as $part)
                    <div class="border-line py-2.5 first:border-r"><div>{{ t('supplier.'.$part) }}</div><b class="text-[24px] leading-tight">{{ taka($owed->$part) }}</b></div>
                @endforeach
            </div>
        @endif
    </section>
    <section>
        <h2 class="pb-3">{{ t('supplier.taken_today') }}</h2>
        @if ($today->taken->isEmpty())<p class="card px-4 py-3">{{ t('supplier.none_today') }}</p>@endif
        @foreach (['taken', 'returned'] as $kind)
            @if ($kind === 'returned' && $today->returned->isNotEmpty())<h2 class="border-t border-line pt-4 pb-3">{{ t('supplier.returned_today') }}</h2>@endif
            @foreach ($today->$kind as $line)
                <div class="flex items-center gap-3 border-t border-line py-2">
                    <x-photo :src="App\Models\Product::photoLink($line->photo)" />
                    <div class="min-w-0 flex-1 leading-snug"><b class="text-[17px]">{{ $line->name }} {{ $line->unit }}</b><div>{{ t($line->price ? 'supplier.line' : 'supplier.line_mixed', ['n' => $line->quantity, 'price' => taka($line->price ?? 0)]) }}</div></div>
                    <b @class(['text-[18px]', 'text-red' => $kind === 'returned'])>{{ $kind === 'returned' ? '−' : '' }}{{ taka($line->amount) }}</b>
                </div>
            @endforeach
        @endforeach
        @if ($today->taken->isNotEmpty() || $today->returned->isNotEmpty())
            <div class="flex items-center justify-between border-t-4 border-double border-ink pt-2.5"><b class="text-[18px]">{{ t('supplier.sum_today') }}</b><b class="text-[24px]">{{ taka($today->total) }}</b></div>
        @endif
    </section>
</x-supplier-page>
