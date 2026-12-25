<b class="text-[18px]">{{ $product->name }} <span class="text-[14px] font-normal text-slate">{{ $product->unit }}</span></b>
<div class="card mt-3">
    <table class="table stack">
        <thead><tr><th>{{ t('prices.history_when') }}</th><th>{{ t('prices.history_which') }}</th><th class="num">{{ t('prices.history_old') }}</th><th class="num">{{ t('prices.history_new') }}</th><th>{{ t('prices.history_who') }}</th></tr></thead>
        <tbody>
            @foreach ($changes as $change)
                <tr>
                    <td class="py-2! font-semibold">{{ day_label($change->created_at) }} {{ clock($change->created_at) }}</td>
                    <td data-label="{{ t('prices.history_which') }}">{{ $change->point_id ? t('prices.cost_head', ['name' => $change->point_name]) : t('products.selling') }}</td>
                    <td class="num" data-label="{{ t('prices.history_old') }}">{{ $change->old_price === null ? t('prices.history_first') : taka($change->old_price) }}</td>
                    <td class="num font-bold" data-label="{{ t('prices.history_new') }}">{{ $change->new_price === null ? t('none') : taka($change->new_price) }}</td>
                    <td data-label="{{ t('prices.history_who') }}">{{ $change->user_name ?? '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
