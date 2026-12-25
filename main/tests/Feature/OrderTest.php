<?php

namespace Tests\Feature;

use App\Services\OrderTotals;
use App\Services\Slots;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrderTest extends TestCase
{
    private function order(int $id): object
    {
        return $this->owner()->table('orders')->find($id);
    }

    private function lastOrder(): object
    {
        return $this->owner()->table('orders')->orderByDesc('id')->first();
    }

    public function test_amounts_match_the_examples_in_the_document(): void
    {
        $total = fn (int $price, int $qty, ?array $coupon = null) => OrderTotals::of([['price' => $price, 'quantity' => $qty]], 2000, 100000, $coupon);
        $this->assertSame(72000, $total(7000, 10)['total']);
        $this->assertSame(97000, $total(19000, 5)['total']);
        $this->assertSame(30000, $total(7000, 4)['total']);
    }

    public function test_free_delivery_is_judged_after_the_discount_and_the_coupon_is_on_goods_only(): void
    {
        $of = fn (int $goods, ?array $coupon = null) => OrderTotals::of([['price' => $goods, 'quantity' => 1]], 2000, 100000, $coupon);
        $this->assertSame(0, $of(100000)['delivery_cost']);
        $this->assertSame(2000, $of(99900)['delivery_cost']);
        // ৳1,020 of goods less ৳30 is under ৳1,000
        $this->assertSame(['subtotal' => 102000, 'discount' => 3000, 'delivery_cost' => 2000, 'total' => 101000], $of(102000, ['type' => 'fixed', 'value' => 3000, 'min' => 50000]));
        $this->assertSame(0, $of(49900, ['type' => 'fixed', 'value' => 3000, 'min' => 50000])['discount']);
        // 5% of ৳999 is ৳49.95, rounded down to ৳49
        $this->assertSame(4900, $of(99900, ['type' => 'percent', 'value' => 5, 'min' => 80000])['discount']);
        // No free minimum set means delivery is never free; ৳0 cost is a real cost
        $this->assertSame(2000, OrderTotals::of([['price' => 900000, 'quantity' => 1]], 2000, null)['delivery_cost']);
        $this->assertSame(0, OrderTotals::of([['price' => 100, 'quantity' => 1]], 0, null)['delivery_cost']);
    }

    public function test_a_phone_order_uses_the_saved_customer_and_is_confirmed(): void
    {
        $one = $this->shop();
        $this->actingAs($one->staff)->getJson('/partner/customers/lookup?phone='.$one->customerPhone)->assertJsonPath('customer.name', 'Customer 1');
        $this->phoneOrder($one, [$one->rice => 10], 72000, by: $one->staff)->assertOk();
        $order = $this->lastOrder();
        $this->assertSame(['confirmed', 'phone', 72000, 1001, 'House 1', 24.38], [$order->status, $order->source, $order->total, $order->number, $order->address, (float) $order->lat]);
        $this->assertSame($one->staff->id, $order->created_by);
    }

    public function test_a_new_customer_needs_every_detail_and_is_saved_with_the_order(): void
    {
        $one = $this->shop();
        $new = ['phone' => '01066666666', 'new_customer' => 1, 'name' => 'নতুন', 'area_id' => $one->area, 'address' => 'বাসা 1', 'landmark' => ''];
        $this->phoneOrder($one, [$one->rice => 1], 9000, $new)->assertJsonValidationErrorFor('landmark');
        $this->phoneOrder($one, [$one->rice => 1], 9000, ['landmark' => 'মসজিদ'] + $new)->assertOk();
        $this->assertSame(1, $this->owner()->table('customers')->where('phone', '01066666666')->count());
        $this->phoneOrder($one, [$one->rice => 1], 9000, ['phone' => '01066666667'])->assertJsonValidationErrorFor('name');
    }

    public function test_a_double_tap_saves_one_order(): void
    {
        $one = $this->shop();
        $key = (string) Str::uuid();
        $first = $this->phoneOrder($one, [$one->rice => 1], 9000, key: $key)->assertOk()->json('go');
        $this->assertSame($first, $this->phoneOrder($one, [$one->rice => 1], 9000, key: $key)->assertOk()->json('go'));
        $this->assertSame(1, $this->owner()->table('orders')->count());
        $this->assertSame(1001, $this->owner()->selectOne('SELECT last_value FROM app.order_numbers')->last_value);
    }

    public function test_the_browser_cannot_set_prices_or_totals(): void
    {
        $one = $this->shop();
        $this->phoneOrder($one, [$one->rice => 10], 100, ['total' => 100, 'price' => 1])->assertUnprocessable()
            ->assertJson(['message' => t('errors.total_changed', ['total' => '৳720']), 'data' => ['prices' => [$one->rice => 7000]]]);
        foreach ([-1, 1.5, 10000, 'x'] as $bad) {
            $this->phoneOrder($one, [$one->rice => $bad], 9000)->assertUnprocessable();
        }
        $this->phoneOrder($one, [$one->rice => 0], 2000)->assertUnprocessable();
        $this->assertSame(0, $this->owner()->table('orders')->count());
    }

    public function test_a_price_change_leaves_old_orders_alone(): void
    {
        $one = $this->shop();
        $this->phoneOrder($one, [$one->rice => 10], 72000)->assertOk();
        $order = $this->lastOrder()->id;
        $this->save($one->owner, '/partner/prices', ['changes' => [['product' => $one->rice, 'old' => 7000, 'new' => '৮০']]])->assertOk();

        $this->assertSame(72000, $this->order($order)->total);
        $this->assertSame(7000, $this->owner()->table('order_items')->where('order_id', $order)->value('price'));
        // Editing keeps the ordered price for rice and takes today's price for the added oil.
        $this->save($one->owner, "/partner/orders/$order", ['items' => [$one->rice => 2, $one->oil => 1], 'seen_total' => 14000 + 19000 + 2000])->assertOk();
        $this->assertSame(35000, $this->order($order)->total);
        $this->phoneOrder($one, [$one->rice => 10], 72000)->assertUnprocessable();
        $this->phoneOrder($one, [$one->rice => 10], 82000)->assertOk();
    }

    public function test_confirming_a_web_order_can_change_quantities_and_rechecks_coupon_and_free_delivery(): void
    {
        $one = $this->shop();
        $coupon = $this->owner()->table('coupons')->insertGetId(['partner_id' => $one->partner, 'code' => 'x', 'type' => 'fixed', 'value' => 3000, 'min_order' => 50000, 'expires_on' => now()]);
        $order = $this->webOrder($one, [$one->rice => 15], ['discount' => 3000, 'delivery_cost' => 0, 'coupon_id' => $coupon, 'coupon_code' => 'x', 'coupon_type' => 'fixed', 'coupon_value' => 3000, 'coupon_min' => 50000]);
        // 8 rice: ৳560, coupon still fits, delivery is no longer free
        $this->save($one->owner, "/partner/orders/$order", ['items' => [$one->rice => 8], 'seen_total' => 55000, 'confirm' => 1])->assertOk();
        $row = $this->order($order);
        $this->assertSame(['confirmed', 56000, 3000, 2000, 55000], [$row->status, $row->subtotal, $row->discount, $row->delivery_cost, $row->total]);
        // 7 rice: ৳490 is under the coupon's minimum
        $this->save($one->owner, "/partner/orders/$order", ['items' => [$one->rice => 7], 'seen_total' => 51000])->assertOk();
        $this->assertSame(0, $this->order($order)->discount);
    }

    public function test_an_order_on_its_way_cannot_be_changed_or_cancelled_here(): void
    {
        $one = $this->shop();
        foreach (['dispatched', 'out_for_delivery', 'delivered', 'cancelled'] as $status) {
            $order = $this->webOrder($one, [$one->rice => 1], ['status' => $status]);
            $this->save($one->owner, "/partner/orders/$order", ['items' => [$one->rice => 2], 'seen_total' => 16000])->assertUnprocessable();
            $this->save($one->owner, "/partner/orders/$order/cancel")->assertUnprocessable();
            $this->assertSame([$status, 9000], [$this->order($order)->status, $this->order($order)->total]);
            $this->actingAs($one->owner)->get("/partner/orders/$order")->assertOk();
        }
    }

    public function test_customer_slots_close_15_minutes_before_and_phone_slots_when_they_end(): void
    {
        $one = $this->shop();
        $this->asDb($one->owner);
        $today = now()->toDateString().'_'.$one->afternoon;
        $customers = fn () => app(Slots::class)->forCustomers()->contains('key', $today);
        $office = fn () => app(Slots::class)->forOffice()->contains('key', $today);

        $this->travelTo(today()->setTime(15, 44)); // 16 minutes before
        $this->assertTrue($customers());
        $this->travelTo(today()->setTime(15, 46)); // 14 minutes before
        $this->assertFalse($customers());
        $this->assertTrue($office());
        $this->phoneOrder($one, [$one->rice => 1], 9000)->assertOk();
        $this->travelTo(today()->setTime(17, 59));
        $this->assertTrue($office());
        $this->travelTo(today()->setTime(18, 0));
        $this->assertFalse($office());
        $this->phoneOrder($one, [$one->rice => 1], 9000)->assertJsonValidationErrorFor('slot');
    }

    public function test_slots_follow_their_days_and_switch(): void
    {
        $one = $this->shop();
        $this->asDb($one->owner);
        $this->owner()->table('slots')->where('id', $one->morning)->update(['days' => '{'.now()->addDay()->dayOfWeek.'}']);
        $this->owner()->table('slots')->where('id', $one->afternoon)->update(['active' => false]);
        $this->assertSame([now()->addDay()->toDateString().'_'.$one->morning], app(Slots::class)->forOffice()->pluck('key')->all());
    }

    public function test_an_area_without_a_delivery_cost_stops_the_order_but_zero_is_fine(): void
    {
        $one = $this->shop();
        $this->owner()->table('customers')->update(['area_id' => $one->areaNoCost]);
        $this->phoneOrder($one, [$one->rice => 1], 7000)->assertJsonValidationErrorFor('phone');
        $this->actingAs($one->owner)->get('/partner/settings')->assertSee(t('settings.cost_missing'));
        $this->save($one->owner, '/partner/settings/costs', ['cost' => [$one->area => '20', $one->areaNoCost => '০'], 'free_min' => '1,000'])->assertOk();
        $this->actingAs($one->owner)->get('/partner/settings')->assertDontSee(t('settings.cost_missing'));
        $this->phoneOrder($one, [$one->rice => 1], 7000)->assertOk();
    }

    public function test_a_new_address_reaches_the_customer_only_when_someone_saves_it(): void
    {
        $one = $this->shop();
        $order = $this->webOrder($one, [$one->rice => 1], ['address' => 'House 99']);
        $this->actingAs($one->staff)->get("/partner/orders/$order")->assertSee(t('orders.address_differs'))->assertSee('House 1');
        $this->save($one->staff, "/partner/orders/$order", ['items' => [$one->rice => 1], 'seen_total' => 9000, 'confirm' => 1])->assertOk();
        $this->assertSame('House 1', $this->owner()->table('customers')->value('address'));
        $this->save($one->staff, "/partner/orders/$order/save-address")->assertOk();
        $customer = $this->owner()->table('customers')->first();
        $this->assertSame(['House 99', null], [$customer->address, $customer->lat]);
    }

    public function test_the_list_filters_and_searches(): void
    {
        $one = $this->shop();
        $this->webOrder($one, [$one->rice => 1], ['name' => 'আজকের', 'number' => 501]);
        $this->webOrder($one, [$one->oil => 1], ['name' => 'কালকের', 'number' => 502, 'delivery_date' => now()->addDay()->toDateString(), 'status' => 'confirmed']);
        $page = fn (string $query) => $this->actingAs($one->owner)->get('/partner/orders?'.$query)->assertOk();
        $page('')->assertSee('আজকের')->assertSee('কালকের');
        $page('day=tomorrow')->assertDontSee('আজকের')->assertSee('কালকের');
        $page('status=new')->assertSee('আজকের')->assertDontSee('কালকের');
        $page('q='.urlencode('৫০২'))->assertDontSee('আজকের')->assertSee('কালকের');
        $page('q=%25')->assertDontSee('কালকের');
        $page('area=x&slot[]=1&page=-3&status[]=1&day[]=today')->assertOk();
    }
}
