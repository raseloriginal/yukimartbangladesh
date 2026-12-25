<?php

namespace App\Services;

use App\Exceptions\UserError;
use App\Models\Catalogue;
use App\Models\Slot;
use App\Support\Limit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** What a customer can do on the website: use a coupon, place an order, check orders by phone number. */
class ShopService
{
    public const LOOKUP_SECONDS = 3600;

    public const LOOKUPS_PER_PHONE = 10;

    // Many phones share one mobile IP address in Bangladesh, so this is looser.
    public const LOOKUPS_PER_IP = 60;

    public const ORDER_SECONDS = 3600;

    public const ORDERS_PER_PHONE = 5;

    public function __construct(private Slots $slots, private Limit $limit) {}

    /** Areas open to customers, by id: name, delivery_cost, partner_id, phone, free_delivery_min. */
    public function areas(): Collection
    {
        return collect(DB::select('SELECT * FROM app.shop_areas()'))->keyBy('id');
    }

    /** The outline of each open area, by id: [[lat, lng], ...]. */
    public function boundaries(): Collection
    {
        return collect(DB::select('SELECT * FROM app.shop_boundaries()'))->mapWithKeys(fn ($area) => [$area->id => json_decode($area->boundary)]);
    }

    /** Selling prices of every partner with an open area: partner_id, catalogue_id, product_id, price. */
    public function prices(): Collection
    {
        return collect(DB::select('SELECT * FROM app.shop_prices()'));
    }

    /** The times a customer can choose from this partner now. */
    public function slotsOf(int $partner): Collection
    {
        return $this->slots->forCustomers(Slot::fromQuery('SELECT * FROM app.shop_slots() WHERE partner_id = ? ORDER BY starts_at', [$partner]));
    }

    /**
     * Places the order once per key. True when an order with this key was already
     * placed with other details: that first order stands and the change did not go through.
     * Without an area_id the order comes from a place no partner serves yet, and goes to the admin.
     *
     * @param  array{name: string, phone: string, area_id: ?int, area_name: ?string, address: string, landmark: string, lat: ?float, lng: ?float,
     *     slot: ?string, coupon: ?string, items: array<int, int>, seen_total: int}  $input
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

            $who = collect($input)->only('name', 'phone', 'address', 'landmark', 'lat', 'lng')->all() + ['web_key' => $key, 'web_input' => $sent];
            if ($input['area_id'] === null) {
                $lines = $this->lines($input['items']);
                $total = OrderTotals::of($lines, 0, null)['total'];
                if ($total !== $input['seen_total']) {
                    throw new UserError(t('shop.total_changed', ['total' => taka($total)]), data: ['prices' => array_column($lines, 'price', 'catalogue_id')]);
                }
                $this->countOrder($input['phone']);
                DB::select('SELECT app.shop_request(?)', [json_encode($who + ['area_name' => $input['area_name'], 'items' => $lines, 'total' => $total])]);
                Live::newRequest();

                return false;
            }

            $area = $this->area($input['area_id']);
            $slot = $this->slot($area, (string) $input['slot']);
            $lines = $this->lines($input['items'], $area->partner_id);
            $coupon = $input['coupon'] !== null ? $this->coupon($area->id, $input['coupon'], $lines) : null;
            $totals = OrderTotals::of($lines, $area->delivery_cost, $area->free_delivery_min, $coupon);
            if ($totals['total'] !== $input['seen_total']) {
                throw new UserError(t('shop.total_changed', ['total' => taka($totals['total'])]), data: [
                    'prices' => array_column($lines, 'price', 'catalogue_id'), 'cost' => $area->delivery_cost, 'free_min' => $area->free_delivery_min, 'coupon' => $coupon,
                ]);
            }

            $this->countOrder($input['phone']);
            $this->write($area, $who + $slot + $totals + ($coupon ? [
                'coupon_id' => $coupon['id'], 'coupon_code' => $coupon['code'], 'coupon_type' => $coupon['type'], 'coupon_value' => $coupon['value'], 'coupon_min' => $coupon['min'],
            ] : []), $lines);

            return false;
        });
    }

    /** Puts an order into the partner's list as New. Returns its id. */
    public function write(object $area, array $order, array $lines): int
    {
        $id = DB::scalar('SELECT app.shop_place(?)', [json_encode($order + ['area_id' => $area->id, 'area_cost' => $area->delivery_cost, 'items' => $lines])]);
        Live::newOrder($area->partner_id);

        return $id;
    }

    /** The open area, or a message when it was closed meanwhile. */
    public function area(int $id): object
    {
        return $this->areas()->get($id) ?? throw new UserError(t('validation.exists', ['attribute' => t('fields.area_id')]), 'area_id');
    }

    /** Keeps fake orders from filling the lists. A retry of the same order is not counted again. */
    private function countOrder(string $phone): void
    {
        if ($minutes = $this->limit->hit(["order:$phone" => self::ORDERS_PER_PHONE], self::ORDER_SECONDS)) {
            throw new UserError(t('shop.too_many_orders', ['n' => self::ORDERS_PER_PHONE, 'minutes' => $minutes, 'time' => clock(now()->addMinutes($minutes))]), 'phone');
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
            throw new UserError(t('shop.too_many', ['minutes' => $minutes, 'time' => clock(now()->addMinutes($minutes))]), 'phone');
        }
    }

    /** The coupon's terms, or a message that says why it cannot be used. */
    public function coupon(int $area, string $code, array $lines): array
    {
        $coupon = DB::selectOne('SELECT * FROM app.shop_coupon(?, ?)', [$area, trim($code)]) ?? throw new UserError(t('shop.coupon_unknown'), 'coupon');
        if ($coupon->expires_on < now()->toDateString()) {
            throw new UserError(t('shop.coupon_expired'), 'coupon');
        }
        $goods = OrderTotals::of($lines, 0, null)['subtotal'];
        if ($goods < $coupon->min_order) {
            throw new UserError(t('shop.coupon_min', ['min' => taka($coupon->min_order), 'more' => taka($coupon->min_order - $goods)]), 'coupon');
        }

        return ['id' => $coupon->id, 'code' => $coupon->code, 'type' => $coupon->type, 'value' => $coupon->value, 'min' => $coupon->min_order];
    }

    /**
     * The order's lines at this partner's prices. Without a partner: the lowest price anyone sells at now.
     *
     * @param  array<int, int>  $quantities  catalogue id => quantity
     */
    public function lines(array $quantities, ?int $partner = null): array
    {
        $quantities = array_filter($quantities);
        if (! $quantities) {
            throw new UserError(t('shop.bag_empty'));
        }
        $prices = $this->prices()->when($partner, fn ($all) => $all->where('partner_id', $partner))->sortByDesc('price')->keyBy('catalogue_id');
        $items = Catalogue::findMany(array_keys($quantities))->keyBy('id');
        if ($gone = array_values(array_filter(array_keys($quantities), fn ($id) => ! isset($prices[$id], $items[$id])))) {
            $names = $items->only($gone)->pluck('name')->join(', ') ?: t('shop.a_product');
            throw new UserError(t($partner ? 'shop.not_here' : 'shop.product_gone', ['names' => $names]), data: ['gone' => $gone]);
        }

        return array_map(fn (int $id) => [
            'catalogue_id' => $id, ...($partner ? ['product_id' => $prices[$id]->product_id] : []),
            'name' => $items[$id]->name, 'unit' => $items[$id]->unit, 'price' => $prices[$id]->price, 'quantity' => $quantities[$id],
        ], array_keys($quantities));
    }

    /** A slot can close while the customer is typing. Then only another slot is asked for. */
    private function slot(object $area, string $key): array
    {
        $open = $this->slotsOf($area->partner_id);
        try {
            return $this->slots->pick($open, $key);
        } catch (UserError) {
            throw new UserError(t($open->isEmpty() ? 'shop.no_slots' : 'shop.slot_closed', ['phone' => phone_label($area->phone)]), 'slot', [
                'slots' => $open->map(fn ($slot) => ['key' => $slot['key'], 'label' => $slot['label']])->all(),
            ]);
        }
    }
}
