<?php

use Illuminate\Support\Carbon;

/** Interface text. Every word shown to a user is in lang/bn/ui.php. */
function t(string $key, array $replace = []): string|array
{
    return __('ui.'.$key, $replace);
}

/** 172000 paisa -> ৳1,720. Grouped the Bangladeshi way: ৳1,25,000. */
function taka(int $paisa): string
{
    $whole = (string) intdiv(abs($paisa), 100);
    $rest = abs($paisa) % 100;
    $last = substr($whole, -3);
    $first = substr($whole, 0, -3);
    if ($first !== '') {
        $first = preg_replace('/\B(?=(\d{2})+$)/', ',', $first).',';
    }

    return ($paisa < 0 ? '−' : '').'৳'.$first.$last.($rest ? sprintf('.%02d', $rest) : '');
}

/** আজ, কাল, গতকাল, or 18 ডিসেম্বর. */
function day_label(DateTimeInterface|string $date, bool $relative = true): string
{
    $date = Carbon::parse($date)->startOfDay();
    $diff = (int) now()->startOfDay()->diffInDays($date, false);
    if ($relative && abs($diff) <= 1) {
        return t(['days.yesterday', 'days.today', 'days.tomorrow'][$diff + 1]);
    }

    return $date->day.' '.t('months.'.$date->month).($date->year === now()->year ? '' : ' '.$date->year);
}

/** 16:00 -> 4:00, 16:30 -> 4:30 */
function clock(DateTimeInterface|string $time): string
{
    return Carbon::parse($time)->format('g:i');
}

/** 19:10 -> সন্ধ্যা 7:10 */
function clock_part(DateTimeInterface $time): string
{
    $part = collect([4 => 'dawn', 6 => 'morning', 12 => 'noon', 16 => 'afternoon', 18 => 'evening', 20 => 'night'])->last(fn ($_, $from) => $from <= $time->format('G'), 'night');

    return t('day_part.'.$part).' '.clock($time);
}

/** বিকেল 4টা–6টা */
function slot_label(string $name, string $start, string $end): string
{
    $hour = fn (string $at) => str_replace(':00', '', clock($at)).t('oclock');

    return $name.' '.$hour($start).'–'.$hour($end);
}

function phone_label(string $phone): string
{
    return substr($phone, 0, 5).'-'.substr($phone, 5);
}

/** The service worker. A new build or a new offline page gives it a new address, so phones fetch it again. */
function worker_url(): string
{
    // Everything the phone keeps: scripts and fonts, the icons, and the offline page with its logo.
    $kept = [public_path('build/manifest.json'), ...glob(public_path('images/app/*')), resource_path('views/offline.blade.php'), resource_path('views/components/logo.blade.php')];

    return '/sw.js?v='.substr(md5(implode('', array_map(md5_file(...), array_filter($kept, is_file(...)))).json_encode(t('offline'))), 0, 10);
}

/** আজ বিকেল 4টা–6টা, for an order as the customer website gets it from the database. */
function card_time(object $order): string
{
    if (! $order->date) {
        return t('shop.by_phone'); // an order no partner has yet
    }

    return day_label($order->date).' '.slot_label($order->slot_name, $order->slot_starts_at, $order->slot_ends_at);
}

/** The panel this page belongs to, or null on the customer website. */
function panel(): ?string
{
    return ['admin' => 'admin', 'partner' => 'partner', 'trip' => 'delivery', 'delivery' => 'delivery', 'supplier' => 'supplier'][request()->segment(1)] ?? null;
}
