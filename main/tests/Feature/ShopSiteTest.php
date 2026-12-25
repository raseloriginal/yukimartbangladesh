<?php

namespace Tests\Feature;

use App\Models\Order;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The customer website, placed through its own pages. */
class ShopSiteTest extends TestCase
{
    /** A new phone or browser. */
    private function visitor(): static
    {
        $this->startSession();
        $this->app['session']->flush();

        return $this;
    }

    private function checkout(object $s, array $items, int $total, array $more = [], ?string $key = null)
    {
        return $this->postJson('/checkout', $more + [
            '_key' => $key ?? (string) Str::uuid(), 'name' => 'নতুন ক্রেতা', 'phone' => '01077777777', 'area_id' => $s->area, 'address' => 'বাসা 40', 'landmark' => 'নীল গেট',
            'slot' => now()->toDateString().'_'.$s->afternoon, 'items' => $items, 'seen_total' => $total,
        ]);
    }

    private function coupon(object $s, array $row = []): int
    {
        return $this->owner()->table('coupons')->insertGetId($row + ['partner_id' => $s->partner, 'code' => 'ছাড় 50', 'type' => 'fixed', 'value' => 5000, 'min_order' => 50000, 'expires_on' => now()->addDay()->toDateString()]);
    }

    private function order(): object
    {
        return $this->owner()->table('orders')->orderByDesc('id')->first();
    }

    private function orders(): int
    {
        return $this->owner()->table('orders')->count();
    }

    /** What the page gives its script. */
    private function config(): array
    {
        preg_match('#id="shop-config">(.*?)</script>#s', $this->visitor()->get('/')->assertOk()->getContent(), $found);

        return json_decode($found[1], true);
    }

    public function test_the_main_address_shows_every_product_and_each_area_has_its_own_prices(): void
    {
        [$one, $two] = [$this->shop('1'), $this->shop('2')];
        $this->owner()->table('products')->where('id', $two->rice)->update(['selling_price' => 6500]);
        $this->owner()->table('products')->where('id', $two->oil)->update(['assigned' => false]);
        $nobody = $this->owner()->table('catalogue')->insertGetId(['category_id' => $one->category, 'name' => 'কেউ বেচে না', 'unit' => '1টি']);
        $this->owner()->table('catalogue')->insert(['category_id' => $one->category, 'name' => 'বন্ধ পণ্য', 'unit' => '1টি', 'active' => false]);
        $this->owner()->table('supplier_products')->update(['cost_price' => 4321]);
        $this->coupon($one);
        foreach (['', 'bag', 'checkout', 'orders'] as $page) {
            $this->get("/$page")->assertOk()->assertDontSee('বন্ধ পণ্য')->assertDontSee('4321')->assertDontSee('43.21')->assertDontSee('partner_id')
                ->assertDontSee('ছাড় 50')->assertDontSee('Area B')->assertDontSee('Customer 1')->assertDontSee('Partner 1');
        }
        $this->get('/')->assertSee('কেউ বেচে না')->assertSee('9:45')->assertSee(t('shop.other_area'));

        $config = $this->config();
        $this->assertSame([[$one->riceItem, 6500, true], [$one->oilItem, 19000, false], [$nobody, null, false]], array_map(fn ($p) => [$p['id'], $p['from'], $p['varies']], $config['products']));
        $this->assertSame([[$one->area, 0], [$two->area, 1]], array_map(fn ($a) => [$a['id'], $a['shop']], $config['areas']));
        $this->assertSame([[$one->riceItem => 7000, $one->oilItem => 19000], [$two->riceItem => 6500]], array_column($config['shops'], 'prices'));

        $this->get('/partner-1')->assertNotFound(); // a partner has no page of their own
        $this->owner()->table('partners')->update(['active' => false]);
        $this->assertSame([], $this->config()['areas']); // the products still show
        $this->get('/')->assertSee('চাল');
    }

    public function test_the_page_can_find_the_area_from_the_location(): void
    {
        $one = $this->shop();
        $outline = [[24.3, 88.5], [24.4, 88.5], [24.4, 88.6]];
        $this->owner()->table('areas')->update(['boundary' => json_encode($outline)]);
        $read = function () {
            preg_match('#id="shop-boundaries">(.*?)</script>#s', $this->visitor()->get('/')->assertOk()->assertSee(t('shop.ask_title'))->getContent(), $found);

            return json_decode($found[1], true);
        };
        $this->assertSame([$one->area => $outline], $read()); // not the area without a delivery cost
        $this->owner()->table('partners')->update(['active' => false]);
        $this->assertSame([], $read());
    }

    public function test_the_area_decides_who_gets_the_order_and_at_which_price(): void
    {
        [$one, $two] = [$this->shop('1'), $this->shop('2')];
        $this->owner()->table('products')->where('id', $two->rice)->update(['selling_price' => 6500]);
        $this->checkout($two, [$two->riceItem => 1], 9000)->assertUnprocessable()->assertJsonPath('data.prices.'.$two->riceItem, 6500);
        $this->checkout($two, [$two->riceItem => 1], 8500)->assertOk();
        $this->assertSame([$two->partner, 8500, $two->rice], [$this->order()->partner_id, $this->order()->total, $this->owner()->table('order_items')->value('product_id')]);
        $this->checkout($one, [$one->riceItem => 1], 9000)->assertOk();
        $this->assertSame([$one->partner, 1002], [$this->order()->partner_id, $this->order()->number]); // one row of numbers for everyone
        $this->checkout($one, [$one->riceItem => 1], 9000, ['slot' => now()->toDateString().'_'.$two->afternoon])->assertJsonValidationErrorFor('slot'); // the other partner's time

        // Not given to this partner, or no price yet: it cannot be ordered here.
        foreach ([['assigned' => false], ['assigned' => true, 'selling_price' => null]] as $change) {
            $this->owner()->table('products')->where('id', $two->oil)->update($change);
            $this->checkout($two, [$two->oilItem => 1], 21000)->assertUnprocessable()->assertJsonPath('data.gone', [$two->oilItem])->assertJsonPath('message', t('shop.not_here', ['names' => 'তেল']));
        }
        $this->checkout($one, [$one->oilItem => 1], 21000)->assertOk();
    }

    public function test_an_order_from_a_place_without_a_partner_goes_to_the_admin(): void
    {
        [$one, $two, $admin] = [$this->shop('1'), $this->shop('2'), $this->admin()];
        $this->owner()->table('products')->where('id', $two->rice)->update(['selling_price' => 6500]);
        $far = ['area_id' => 0, 'area_name' => 'দূরের গ্রাম', 'slot' => null];
        $key = (string) Str::uuid();
        $this->checkout($one, [$one->riceItem => 2], 13000, ['area_name' => ''] + $far)->assertJsonValidationErrorFor('area_name');
        $this->checkout($one, [$one->riceItem => 2], 14000, $far)->assertUnprocessable()->assertJsonPath('data.prices.'.$one->riceItem, 6500);
        $this->checkout($one, [$one->riceItem => 2], 13000, $far, $key)->assertOk();
        $this->checkout($one, [$one->riceItem => 2], 13000, $far, $key)->assertOk(); // a double tap
        $this->assertSame([0, 1], [$this->orders(), $this->owner()->table('requests')->count()]);
        $this->get('/placed')->assertOk()->assertSee('1001')->assertSee('দূরের গ্রাম')->assertSee(t('shop.by_phone'))->assertSee('৳130');
        $this->postJson('/orders', ['phone' => '01077777777'])->assertOk();
        $this->get('/orders/all')->assertSee('1001')->assertSee(t('shop.by_phone'));
        $this->get('/orders/1001')->assertOk()->assertDontSee('দূরের গ্রাম')->assertDontSee('নতুন ক্রেতা');

        // Only the admin sees it, and gives it to a partner who has the goods.
        $request = $this->owner()->table('requests')->sole();
        $this->actingAs($admin)->get('/admin/requests')->assertOk()->assertSee('দূরের গ্রাম')->assertSee('01077-777777');
        $this->actingAs($one->owner)->get('/admin/requests')->assertForbidden();
        $this->save($one->owner, "/admin/requests/$request->id/give", ['area_id' => $one->area])->assertForbidden();
        $give = fn (int $area) => $this->save($admin, "/admin/requests/$request->id/give", ['area_id' => $area]);
        $this->owner()->table('products')->where('id', $two->rice)->update(['assigned' => false]);
        $give($two->area)->assertJsonPath('errors.area_id.0', t('requests.missing', ['names' => 'চাল']));
        $give($one->areaNoCost)->assertJsonValidationErrorFor('area_id');
        $give($one->area)->assertOk();
        $order = $this->order();
        $this->assertSame([$one->partner, 1001, 'new', 'web', 16000, 'বাসা 40'], [$order->partner_id, $order->number, $order->status, $order->source, $order->total, $order->address]); // at this partner's price
        $give($one->area)->assertUnprocessable(); // only once
        $this->save($admin, "/admin/requests/$request->id/cancel")->assertUnprocessable();
        $this->actingAs($one->owner)->get("/partner/orders/$order->id")->assertOk()->assertSee('বাসা 40');
        $this->visitor()->postJson('/orders', ['phone' => '01077777777']);
        $this->assertSame(1, substr_count($this->get('/orders/all')->getContent(), 'href="http://localhost:8000/orders/1001"')); // not twice

        $this->checkout($one, [$one->riceItem => 1], 7000, $far)->assertOk();
        $second = $this->owner()->table('requests')->max('id');
        $this->save($admin, "/admin/requests/$second/cancel")->assertOk();
        $this->assertSame('cancelled', $this->owner()->table('requests')->find($second)->status);
        $this->get('/orders/1003')->assertRedirect('/orders');
    }

    public function test_a_guest_order_is_new_and_makes_the_customer(): void
    {
        $one = $this->shop();
        $this->checkout($one, [$one->riceItem => 10], 72000, ['phone' => '+880 1077-777777', 'lat' => '24.381', 'lng' => '88.591'])->assertOk()->assertJson(['go' => 'http://localhost:8000/placed']);
        $order = $this->order();
        $this->assertSame(['web', 'new', '01077777777', 72000, 1001, null, 24.381], [$order->source, $order->status, $order->phone, $order->total, $order->number, $order->created_by, (float) $order->lat]);
        $customer = $this->owner()->table('customers')->find($order->customer_id);
        $this->assertSame(['নতুন ক্রেতা', 'বাসা 40', 24.381, null], [$customer->name, $customer->address, (float) $customer->lat, $customer->verified_at]);
        $this->assertSame([[$one->rice, 'চাল', 7000, 10]], $this->owner()->table('order_items')->get()->map(fn ($i) => [$i->product_id, $i->name, $i->price, $i->quantity])->all());
        $this->assertSame(['new'], $this->owner()->table('order_events')->pluck('event')->all());

        $this->get('/placed')->assertOk()->assertSee('1001')->assertSee('বাসা 40')->assertSee('01077-777777')->assertSee('৳720');
        $this->get('/orders/1001')->assertOk()->assertDontSee('বাসা 40')->assertDontSee('নতুন ক্রেতা');
        $this->get('/orders/all')->assertRedirect('/orders'); // placing an order does not open the whole list of that number
        // The partner calls, then confirms it like any other order.
        $this->save($one->owner, "/partner/orders/$order->id", ['items' => [$one->rice => 10], 'seen_total' => 72000, 'confirm' => 1])->assertOk();
        $this->assertSame('confirmed', $this->order()->status);
        // Someone else's browser sees nothing of it.
        $this->visitor()->get('/placed')->assertRedirect('/');
        $this->get('/orders/1001')->assertRedirect('/orders');
    }

    public function test_an_existing_number_is_never_changed_or_revealed(): void
    {
        $one = $this->shop();
        $before = $this->owner()->table('customers')->find($one->customer);
        $known = $this->checkout($one, [$one->riceItem => 1], 9000, ['phone' => $one->customerPhone, 'lat' => 24.1, 'lng' => 88.1]);
        $first = $this->get('/placed')->assertDontSee('Customer 1')->assertDontSee('House 1');
        $new = $this->checkout($one, [$one->riceItem => 1], 9000);
        $this->assertSame($new->json(), $known->json());
        $this->assertEquals($before, $this->owner()->table('customers')->find($one->customer));

        // The partner sees that the address differs.
        $id = $this->owner()->table('orders')->where('customer_id', $one->customer)->value('id');
        $this->actingAs($one->owner)->get("/partner/orders/$id")->assertOk()->assertSee(t('orders.address_differs'))->assertSee('বাসা 40')->assertSee('House 1');

        // Typed the same address again: the delivery man gets the saved pin, the customer's page says nothing of it.
        $this->visitor()->checkout($one, [$one->riceItem => 1], 9000, ['phone' => $one->customerPhone, 'address' => 'house 1'])->assertOk();
        $this->assertSame(24.38, (float) $this->order()->lat);
        $this->get('/placed')->assertDontSee('24.38');
    }

    public function test_a_slot_closes_15_minutes_before_it_starts_and_only_the_slot_is_asked_again(): void
    {
        $one = $this->shop();
        $today = now()->toDateString();
        $this->travelTo(now()->setTime(15, 44)); // 16 minutes before
        $this->get('/checkout')->assertSee("{$today}_$one->afternoon");
        $this->checkout($one, [$one->riceItem => 1], 9000)->assertOk();

        $this->travelTo(now()->setTime(15, 46)); // 14 minutes before
        $this->get('/checkout')->assertOk()->assertDontSee("{$today}_$one->afternoon");
        $reply = $this->checkout($one, [$one->riceItem => 1], 9000)->assertUnprocessable()->assertJsonPath('errors.slot.0', t('shop.slot_closed'));
        $tomorrow = now()->addDay()->toDateString();
        $this->assertSame(["{$tomorrow}_$one->morning", "{$tomorrow}_$one->afternoon"], array_column($reply->json('data.slots'), 'key'));
        $this->assertSame(1, $this->orders());
        $this->checkout($one, [$one->riceItem => 1], 9000, ['slot' => now()->addDays(2)->toDateString().'_'.$one->morning])->assertUnprocessable();
        $this->checkout($one, [$one->riceItem => 1], 9000, ['slot' => "{$tomorrow}_$one->morning"])->assertOk();
    }

    public function test_a_web_order_after_the_dispatch_waits_for_a_second_trip(): void
    {
        $one = $this->shop();
        $send = fn () => $this->save($one->owner, '/partner/dispatch', ['area_ids' => [$one->area], 'date' => now()->toDateString(), 'slot_id' => $one->afternoon,
            'delivery_man_id' => $one->man->id, 'opening_cash' => '0', 'seen_count' => 1, 'seen_total' => 9000]);
        $this->phoneOrder($one, [$one->rice => 1], 9000)->assertOk();
        $send()->assertOk();
        $this->visitor()->checkout($one, [$one->riceItem => 1], 9000)->assertOk(); // dispatching did not close the slot
        $order = $this->order();
        $send()->assertUnprocessable(); // not confirmed yet
        $this->save($one->owner, "/partner/orders/$order->id", ['items' => [$one->rice => 1], 'seen_total' => 9000, 'confirm' => 1])->assertOk();
        $send()->assertOk();
        $this->assertCount(2, $this->owner()->table('orders')->distinct()->pluck('trip_id'));
    }

    public function test_the_server_works_out_the_amount_and_refuses_another_one(): void
    {
        $one = $this->shop();
        $this->checkout($one, [$one->riceItem => 1], 100)->assertUnprocessable()->assertJsonPath('data.prices.'.$one->riceItem, 7000);
        $this->owner()->table('products')->where('id', $one->rice)->update(['selling_price' => 7500]);
        $this->checkout($one, [$one->riceItem => 1], 9000)->assertUnprocessable()->assertJson(['message' => t('shop.total_changed', ['total' => '৳95'])]);
        $this->checkout($one, [$one->riceItem => 1], 9500)->assertOk();
        $this->owner()->table('products')->where('id', $one->rice)->update(['selling_price' => 9900]);
        $this->assertSame(9500, $this->order()->total); // a later price change leaves it alone

        $this->checkout($one, [$one->oilItem => 6], 114000)->assertOk(); // free from ৳1,000
        $this->assertSame([0, 2000], [$this->order()->delivery_cost, $this->order()->area_cost]);
        $this->owner()->table('products')->where('id', $one->oil)->update(['assigned' => false]);
        $this->checkout($one, [$one->riceItem => 1, $one->oilItem => 1], 1)->assertUnprocessable()->assertJsonPath('data.gone', [$one->oilItem]);
        $this->checkout($one, [], 0)->assertJsonValidationErrorFor('items');
        $this->checkout($one, [$one->riceItem => 0], 0)->assertUnprocessable();
        $this->checkout($one, [$one->riceItem => 1], 11900, ['area_id' => $one->areaNoCost])->assertJsonValidationErrorFor('area_id');
        $this->checkout($one, [$one->riceItem => -1], 0)->assertJsonValidationErrorFor('items.'.$one->riceItem);
        $this->checkout($one, [$one->riceItem => 1], 11900, ['landmark' => '', 'phone' => '0107'])->assertJsonValidationErrors(['landmark', 'phone']);
        $this->checkout($one, [999999 => 1], 9000)->assertUnprocessable();
        $this->assertSame(2, $this->orders());
    }

    public function test_coupons(): void
    {
        $one = $this->shop();
        $this->coupon($one);
        $this->coupon($one, ['code' => 'TEN', 'type' => 'percent', 'value' => 10, 'min_order' => 0]);
        $this->coupon($one, ['code' => 'old', 'expires_on' => now()->subDay()->toDateString()]);
        $this->coupon($one, ['code' => 'today', 'expires_on' => now()->toDateString(), 'min_order' => 0]);
        $this->coupon($one, ['code' => 'off', 'active' => false]);
        $two = $this->shop('2');
        $this->coupon($two, ['code' => 'theirs']);
        $try = fn (string $code, int $rice = 10) => $this->postJson('/coupon', ['coupon' => $code, 'area_id' => $one->area, 'items' => [$one->riceItem => $rice]]);

        $try(' ten ')->assertOk()->assertJsonPath('coupon.value', 10);
        $try('today')->assertOk();
        $try('old')->assertJsonPath('errors.coupon.0', t('shop.coupon_expired'));
        foreach (['off', 'theirs', 'x'] as $code) {
            $try($code)->assertJsonPath('errors.coupon.0', t('shop.coupon_unknown'));
        }
        $try('ছাড় ৫০', 7)->assertJsonPath('errors.coupon.0', t('shop.coupon_min', ['min' => '৳500', 'more' => '৳10'])); // Bangla digits too

        $this->checkout($one, [$one->riceItem => 10], 67000, ['coupon' => 'ছাড় 50'])->assertOk();
        $order = $this->order();
        $this->assertSame([5000, 'ছাড় 50', 'fixed', 5000, 50000, 67000], [$order->discount, $order->coupon_code, $order->coupon_type, $order->coupon_value, $order->coupon_min, $order->total]);
        // ৳1,050 − 10% = ৳945: free delivery is judged after the discount.
        $this->checkout($one, [$one->riceItem => 15], 96500, ['coupon' => 'TEN'])->assertOk();
        $this->checkout($one, [$one->riceItem => 1], 4000, ['coupon' => 'ছাড় 50'])->assertJsonValidationErrorFor('coupon');
        $this->owner()->table('coupons')->update(['active' => false]);
        $this->checkout($one, [$one->riceItem => 10], 67000, ['coupon' => 'ছাড় 50'])->assertJsonValidationErrorFor('coupon');
        $this->assertSame(2, $this->orders());
    }

    public function test_a_double_tap_or_a_retry_orders_once(): void
    {
        $one = $this->shop();
        $key = (string) Str::uuid();
        $this->checkout($one, [$one->riceItem => 1], 9000, key: $key)->assertOk();
        $this->owner()->table('products')->update(['selling_price' => 9900]);
        $this->travelTo(now()->setTime(17, 0)); // the retry comes after the slot closed
        $this->checkout($one, [$one->riceItem => 1], 9000, key: $key, more: ['slot' => now()->toDateString().'_'.$one->afternoon])->assertOk();
        $this->get('/placed')->assertDontSee(t('shop.already'));
        // Changed after the lost reply: the first order stands, and the page says so.
        $this->checkout($one, [$one->oilItem => 5], 51500, key: $key)->assertOk();
        $this->get('/placed')->assertSee(t('shop.already'))->assertSee('৳90');
        $this->assertSame(1, $this->orders());
        $this->checkout($one, [$one->riceItem => 1], 11900, key: 'x')->assertUnprocessable();
    }

    public function test_one_number_places_5_orders_an_hour(): void
    {
        [$one, $two] = [$this->shop('1'), $this->shop('2')];
        $key = (string) Str::uuid();
        $this->checkout($one, [$one->riceItem => 1], 1)->assertUnprocessable(); // an order that did not go through is not counted
        for ($i = 0; $i < 3; $i++) {
            $this->checkout($one, [$one->riceItem => 1], 9000, key: $key)->assertOk(); // nor is a retry
        }
        for ($i = 2; $i <= 5; $i++) {
            $this->visitor()->checkout($one, [$one->riceItem => 1], 9000)->assertOk();
        }
        $message = t('shop.too_many_orders', ['n' => 5, 'minutes' => 60, 'time' => '10:00']);
        $this->checkout($one, [$one->riceItem => 1], 9000)->assertUnprocessable()->assertJsonPath('errors.phone.0', $message);
        $this->assertSame(5, $this->orders());
        $this->checkout($one, [$one->riceItem => 1], 9000, key: $key)->assertOk(); // its page still opens
        $this->checkout($one, [$one->riceItem => 1], 9000, ['phone' => '01077777778'])->assertOk();
        $this->checkout($two, [$two->riceItem => 1], 9000)->assertUnprocessable(); // another area is the same shop
        $this->phoneOrder($one, [$one->rice => 1], 9000, ['phone' => '01077777777'])->assertOk(); // the partner can always add one
        $this->travel(61)->minutes();
        $this->visitor()->checkout($one, [$one->riceItem => 1], 9000)->assertOk();
    }

    public function test_check_order_shows_every_order_of_a_number_and_nothing_private(): void
    {
        [$one, $two] = [$this->shop('1'), $this->shop('2')];
        $this->phoneOrder($one, [$one->rice => 10], 72000)->assertOk();
        $phoneOrder = $this->order();
        $web = $this->webOrder($one, [$one->oil => 5, $one->rice => 2], ['number' => 1002, 'discount' => 5000]);
        $this->webOrder($two, [$two->rice => 1], ['number' => 777, 'phone' => $one->customerPhone, 'area_id' => $two->area, 'customer_id' => $two->customer]);
        $this->webOrder($one, [$one->rice => 1], ['number' => 888, 'phone' => '01066666666']);
        $this->owner()->table('customer_ledger')->insert(['partner_id' => $one->partner, 'customer_id' => $one->customer, 'order_id' => $phoneOrder->id, 'amount' => 34500, 'type' => 'order_due', 'entry_date' => now()]);
        // Partly delivered: only what was taken, and the coupon is gone.
        $this->owner()->table('orders')->where('id', $web)->update(['status' => 'partially_delivered', 'final_total' => 40000]);
        $this->owner()->table('order_items')->where(['order_id' => $web, 'product_id' => $one->oil])->update(['taken' => 2]);
        $this->owner()->table('order_items')->where(['order_id' => $web, 'product_id' => $one->rice])->update(['taken' => 0]);

        $this->visitor()->postJson('/orders', ['phone' => $one->customerPhone])->assertOk();
        $list = $this->get('/orders/all')->assertOk()->assertSee('1001')->assertSee('1002')->assertSee('777')->assertDontSee('888')->assertSee('৳720')->assertSee('৳400');
        $detail = $this->get('/orders/1002')->assertOk()->assertSee(t('status.partially_delivered'))->assertSee('৳380')->assertDontSee(t('shop.coupon_row'));
        $steps = $this->get("/orders/$phoneOrder->number")->assertOk()->assertSee(t('shop.step_now'));
        foreach ([$list, $detail, $steps] as $page) {
            foreach (['Customer', 'House 1', 'Mosque', '24.38', '88.59', '345', 'delivery_man', 'Area A', 'Partner'] as $private) {
                $page->assertDontSee($private);
            }
        }
        $this->get('/orders/888')->assertRedirect('/orders');
        // A number nobody has used.
        $this->postJson('/orders', ['phone' => '01099999999'])->assertOk();
        $this->get('/orders/all')->assertSee(t('shop.no_orders'));
    }

    public function test_new_lookups_are_limited_per_phone_and_per_ip(): void
    {
        $this->shop();
        $look = fn (string $phone, string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/orders', ['phone' => $phone]);
        $this->visitor();
        $look('01070000000', '10.0.0.1')->assertOk();
        for ($i = 0; $i < 15; $i++) {
            $look('01070000000', '10.0.0.1')->assertOk(); // the same number on the same phone is not a new lookup
            $this->get('/orders/all')->assertOk();
        }
        for ($i = 2; $i <= 10; $i++) {
            $this->visitor();
            $look('01070000000', "10.0.0.$i")->assertOk();
        }
        $this->visitor();
        $look('01070000000', '10.0.0.99')->assertUnprocessable()->assertJsonPath('errors.phone.0', t('shop.too_many', ['minutes' => 60, 'time' => '10:00']));
        $this->get('/orders/all')->assertRedirect('/orders');

        for ($i = 0; $i < 60; $i++) {
            $look('0107111'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), '10.0.1.1')->assertOk();
        }
        $look('01072222222', '10.0.1.1')->assertUnprocessable();
        $this->travel(61)->minutes();
        $look('01070000000', '10.0.1.1')->assertOk();
    }

    public function test_a_logged_in_partner_is_a_visitor_on_the_shop_page(): void
    {
        [$one, $two] = [$this->shop('1'), $this->shop('2')];
        $this->actingAs($one->owner)->get('/')->assertOk()->assertDontSee('Customer 1');
        $this->actingAs($one->owner);
        $this->checkout($two, [$two->riceItem => 1], 9000)->assertOk();
        $this->assertSame([$two->partner, null], [$this->order()->partner_id, $this->order()->created_by]);
        $this->actingAs($one->owner)->get('/partner/orders')->assertOk();
        $this->assertSame(0, Order::count());
    }
}
