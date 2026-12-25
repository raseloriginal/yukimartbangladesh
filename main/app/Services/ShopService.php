<?php

namespace App\Services;

use App\Exceptions\UserError;
use App\Models\Area;
use App\Models\Partner;
use App\Models\Product;
use App\Support\Limit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** What a customer can do on a shop's website: use a coupon, place an order, check orders by phone number. */
class ShopService
{
    public const LOOKUP_SECONDS = 3600;

    public const LOOKUPS_PER_PHONE = 10;

    // Many phones share one mobile IP address in Bangladesh, so this is looser.
    public const LOOKUPS_PER_IP = 60;

    public const ORDER_SECONDS = 3600;

    public const ORDERS_PER_PHONE = 5;

    private Partner $shop;

    public function __construct(private Slots $slots, private Limit $limit)
    {
        $this->shop = app('shop');
    }

    /**
     * Places the order once per key. True when an order with this key was already
     * placed with other details: that first order stands and the change did not go through.
     *
     * @param  array{name: string, phone: string, area_id: int, address: string, landmark: string, lat: ?float, lng: ?float,
     *     slot: string, coupon: ?string, items: array<int, int>, seen_total: int}  $input
     */
    public function place(string $key, array $input): bool
    {
        if (! Str::isUuid($key)) {
            throw new UserError(t('errors.reload'));
        }

        return DB::transaction(function () use ($key, $input) {
            $sent = md5(json_encode($input));
            if ($first = $this->placed($key)) {
                return $first->input !== $sent;
            }

            $slot = $this->slot($input['slot']);
            $area = Area::findOrFail($input['area_id']);
            $lines = $this->lines($input['items']);
            $coupon = $input['coupon'] !== null ? $this->coupon($input['coupon'], $lines) : null;
            $totals = OrderTotals::of($lines, $area->delivery_cost, $this->shop->free_delivery_min, $coupon);
            if ($totals['total'] !== $input['seen_total']) {
                throw new UserError(t('shop.total_changed', ['total' => taka($totals['total'])]), data: $this->current($lines, $coupon));
            }

            $this->countOrder($input['phone']);
            DB::select('SELECT app.shop_place(?)', [json_encode([
                ...collect($input)->only('name', 'phone', 'area_id', 'address', 'landmark', 'lat', 'lng'),
                ...$slot,
                ...$totals,
                ...($coupon ? ['coupon_id' => $coupon['id'], 'coupon_code' => $coupon['code'], 'coupon_type' => $coupon['type'], 'coupon_value' => $coupon['value'], 'coupon_min' => $coupon['min']] : []),
                'area_cost' => $area->delivery_cost,
                'web_key' => $key,
                'web_input' => $sent,
                'items' => $lines,
            ])]);
            Live::newOrder($this->shop->id);

            return false;
        });
    }

    /** Keeps fake orders from filling the partner's list. A retry of the same order is not counted again. */
    private function countOrder(string $phone): void
    {
        if ($minutes = $this->limit->hit(["order:{$this->shop->id}:$phone" => self::ORDERS_PER_PHONE], self::ORDER_SECONDS)) {
            throw new UserError(t('shop.too_many_orders', ['n' => self::ORDERS_PER_PHONE, 'minutes' => $minutes, 'time' => clock(now()->addMinutes($minutes)), 'phone' => phone_label($this->shop->phone)]), 'phone');
        }
    }

    /** The order this phone placed with this key, with the address it typed. */
    public function placed(string $key): ?object
    {
        $row = DB::scalar('SELECT app.shop_placed(?)', [$key]);

        return $row ? json_decode($row) : null;
    }

    /** Every order of a number. The database gives no name, address, location or due here. */
    public function orders(string $phone): Collection
    {
        return collect(DB::select('SELECT app.shop_orders(?) AS card', [$phone]))->map(fn ($row) => json_decode($row->card));
    }

    /** Anyone can type any number, so new lookups are counted. */
    public function countLookup(string $phone, string $ip): void
    {
        $minutes = $this->limit->hit(["orders:phone:$phone" => self::LOOKUPS_PER_PHONE, "orders:ip:$ip" => self::LOOKUPS_PER_IP], self::LOOKUP_SECONDS);
        if ($minutes) {
            throw new UserError(t('shop.too_many', ['minutes' => $minutes, 'time' => clock(now()->addMinutes($minutes)), 'phone' => phone_label($this->shop->phone)]), 'phone');
        }
    }

    /** The coupon's terms, or a message that says why it cannot be used. */
    public function coupon(string $code, array $lines): array
    {
        $coupon = DB::selectOne('SELECT * FROM app.shop_coupon(?)', [trim($code)]) ?? throw new UserError(t('shop.coupon_unknown'), 'coupon');
        if ($coupon->expires_on < now()->toDateString()) {
            throw new UserError(t('shop.coupon_expired'), 'coupon');
        }
        $goods = OrderTotals::of($lines, 0, null)['subtotal'];
        if ($goods < $coupon->min_order) {
            throw new UserError(t('shop.coupon_min', ['min' => taka($coupon->min_order), 'more' => taka($coupon->min_order - $goods)]), 'coupon');
        }

        return ['id' => $coupon->id, 'code' => $coupon->code, 'type' => $coupon->type, 'value' => $coupon->value, 'min' => $coupon->min_order];
    }

    /** @param  array<int, int>  $quantities  product id => quantity */
    public function lines(array $quantities): array
    {
        $quantities = array_filter($quantities);
        $products = Product::findMany(array_keys($quantities))->keyBy('id');
        if ($gone = array_values(array_diff(array_keys($quantities), $products->keys()->all()))) {
            throw new UserError(t('shop.product_gone'), data: ['gone' => $gone]);
        }
        if (! $quantities) {
            throw new UserError(t('shop.bag_empty'));
        }

        return $products->map(fn (Product $p) => [
            'product_id' => $p->id, 'name' => $p->name, 'unit' => $p->unit, 'price' => $p->selling_price, 'quantity' => $quantities[$p->id],
        ])->sortBy(fn ($line) => array_search($line['product_id'], array_keys($quantities)))->values()->all();
    }

    /** A slot can close while the customer is typing. Then only another slot is asked for. */
    private function slot(string $key): array
    {
        $open = $this->slots->forCustomers();
        try {
            return $this->slots->pick($open, $key);
        } catch (UserError) {
            throw new UserError(t($open->isEmpty() ? 'shop.no_slots' : 'shop.slot_closed', ['phone' => phone_label($this->shop->phone)]), 'slot', [
                'slots' => $open->map(fn ($slot) => ['key' => $slot['key'], 'label' => $slot['label']])->all(),
            ]);
        }
    }

    /** What the page should show now, when a price, a cost or a coupon changed while it was open. */
    private function current(array $lines, ?array $coupon): array
    {
        return [
            'prices' => array_column($lines, 'price', 'product_id'),
            'costs' => Area::pluck('delivery_cost', 'id'),
            'free_min' => $this->shop->free_delivery_min,
            'coupon' => $coupon,
        ];
    }
}
