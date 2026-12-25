<?php

namespace Tests\Feature;

use Tests\TestCase;

class ShopTest extends TestCase
{
    public function test_prices_save_together_and_history_records_who_and_what(): void
    {
        $one = $this->shop();
        $change = fn ($product, $point, $old, $new) => compact('product', 'point', 'old', 'new');
        $this->save($one->owner, '/partner/prices', ['changes' => [
            $change($one->rice, null, 7000, '৳75'), $change($one->rice, $one->supplier1, 6200, '65'), $change($one->oil, null, 19000, '1,250'),
        ]])->assertOk()->assertJson(['message' => t('prices.saved', ['n' => 3])]);
        $last = $this->owner()->table('price_history')->where('product_id', $one->rice)->orderByDesc('id')->limit(2)->get();
        $this->assertSame([[$one->supplier1, 6200, 6500, $one->owner->id], [null, 7000, 7500, $one->owner->id]], $last->map(fn ($h) => [$h->point_id, $h->old_price, $h->new_price, $h->user_id])->all());
        $this->actingAs($one->owner)->get("/partner/products/$one->rice/history")->assertOk()->assertSee('৳75')->assertSee('partner 1');

        // One bad or outdated cell saves nothing.
        $this->save($one->owner, '/partner/prices', ['changes' => [$change($one->rice, null, 7500, '90'), $change($one->oil, null, 19000, '200')]])->assertUnprocessable();
        $this->save($one->owner, '/partner/prices', ['changes' => [$change($one->rice, null, 7500, '12.5')]])->assertUnprocessable();
        $this->assertSame(7500, $this->owner()->table('products')->where('id', $one->rice)->value('selling_price'));
    }

    public function test_a_partner_sets_prices_and_cannot_change_the_product_itself(): void
    {
        $one = $this->shop();
        $url = "/partner/products/$one->rice";
        $data = ['selling_price' => '৭৫', 'carries' => [$one->supplier1 => 1], 'cost' => [$one->supplier1 => '61', $one->supplier2 => '40']];
        $this->save($one->owner, $url, ['cost' => [$one->supplier1 => '']] + $data)->assertJsonValidationErrorFor("cost.$one->supplier1");
        $this->save($one->owner, $url, ['selling_price' => ''] + $data)->assertJsonValidationErrorFor('selling_price');
        $this->save($one->owner, $url, $data + ['name' => 'আমার নাম', 'active' => 0])->assertOk();
        $product = $this->owner()->table('products')->find($one->rice);
        $this->assertSame(['চাল', 7500, true], [$product->name, $product->selling_price, $product->active]);
        $costs = fn () => $this->owner()->table('supplier_products')->where('product_id', $one->rice)->get()->map(fn ($r) => [$r->point_id, $r->cost_price])->all();
        $this->assertSame([[$one->supplier1, 6100]], $costs());
        $this->save($one->owner, $url, ['carries' => [$one->supplier2 => 1]] + $data)->assertOk();
        $this->assertSame([[$one->supplier2, 4000]], $costs());

        $this->save($one->owner, '/partner/products', $data + ['name' => 'নতুন', 'unit' => '1টি'])->assertMethodNotAllowed(); // only the admin adds products
        $this->actingAs($one->owner)->get('/partner/products')->assertOk()->assertDontSee(t('products.add'));
        $this->owner()->table('products')->where('id', $one->rice)->update(['assigned' => false]);
        $this->save($one->owner, $url, $data)->assertNotFound();
        $this->phoneOrder($one, [$one->rice => 1], 9500)->assertUnprocessable();
    }

    public function test_a_given_product_waits_for_its_first_price(): void
    {
        $one = $this->shop();
        $item = $this->owner()->table('catalogue')->insertGetId(['category_id' => $one->category, 'name' => 'নতুন পণ্য', 'unit' => '1টি']);
        $id = $this->owner()->table('products')->insertGetId(['partner_id' => $one->partner, 'catalogue_id' => $item]);
        $this->actingAs($one->owner)->get('/partner/products')->assertSee('নতুন পণ্য')->assertSee(t('products.missing', ['n' => 1]));
        $this->actingAs($one->owner)->get('/partner/prices')->assertOk()->assertSee('নতুন পণ্য');
        $this->actingAs($one->owner)->get('/partner/orders/new')->assertOk()->assertDontSee('নতুন পণ্য');
        $this->phoneOrder($one, [$id => 1], 2000)->assertUnprocessable();
        $this->assertSame(0, $this->owner()->table('price_history')->where('product_id', $id)->count());
        $this->save($one->owner, '/partner/prices', ['changes' => [['product' => $id, 'point' => null, 'old' => null, 'new' => '50']]])->assertOk();
        $this->assertSame([null, 5000], array_values((array) $this->owner()->table('price_history')->where('product_id', $id)->first(['old_price', 'new_price'])));
        $this->phoneOrder($one, [$id => 1], 7000)->assertOk();
    }

    public function test_a_supplier_gets_a_login_and_can_be_switched_off(): void
    {
        $one = $this->shop();
        $data = ['name' => 'নতুন দোকান', 'phone' => '01077777777', 'lat' => '24.37', 'lng' => '88.6'];
        $this->save($one->owner, '/partner/suppliers', ['lat' => ''] + $data)->assertJsonValidationErrorFor('lat');
        $this->save($one->owner, '/partner/suppliers', $data)->assertOk()->assertJsonStructure(['login' => ['password']]);
        $user = $this->owner()->table('users')->where('phone', '01077777777')->first();
        $this->assertSame('supplier', $user->role);
        // A number that is taken leaves no half-made supplier behind.
        $this->save($one->owner, '/partner/suppliers', $data)->assertJsonValidationErrorFor('phone');
        $this->assertSame(1, $this->owner()->table('collection_points')->where('phone', '01077777777')->count());

        $this->save($one->owner, "/partner/suppliers/$user->point_id", $data)->assertOk();
        $this->assertFalse($this->owner()->table('users')->find($user->id)->active);
        $this->assertFalse($this->owner()->table('collection_points')->find($user->point_id)->active);
    }

    public function test_own_store_goods_are_kept_as_lots(): void
    {
        $one = $this->shop();
        $url = "/partner/own-store/$one->store/lots";
        $lot = ['product_id' => $one->rice, 'quantity' => '৫০', 'cost_price' => '60', 'bought_on' => now()->toDateString()];
        $this->save($one->owner, $url, $lot)->assertOk();
        $row = $this->owner()->table('lots')->first();
        $this->assertSame([50, 50, 300000, 300000], [$row->quantity, $row->remaining, $row->total_cost, $row->remaining_cost]);
        $this->assertSame(1, $this->owner()->table('lot_movements')->count());
        $this->save($one->owner, $url, ['bought_on' => now()->addDay()->toDateString()] + $lot)->assertJsonValidationErrorFor('bought_on');
        $this->save($one->owner, "/partner/own-store/$one->supplier1/lots", $lot)->assertNotFound();
        $this->actingAs($one->owner)->get('/partner/own-store')->assertSee('৳3,000');
    }

    public function test_slots_and_coupons_are_checked(): void
    {
        $one = $this->shop();
        $slot = ['name' => 'রাত', 'starts_at' => '19:00', 'ends_at' => '21:00', 'days' => ['0', '6']];
        $this->save($one->owner, '/partner/settings/slots', ['ends_at' => '18:00'] + $slot)->assertJsonValidationErrorFor('ends_at');
        $this->save($one->owner, '/partner/settings/slots', ['days' => []] + $slot)->assertJsonValidationErrorFor('days');
        $this->save($one->owner, '/partner/settings/slots', $slot)->assertOk();
        $coupon = ['code' => 'Welcome', 'type' => 'percent', 'value' => '১০', 'min_order' => '500', 'expires_on' => now()->addMonth()->toDateString()];
        $this->save($one->owner, '/partner/settings/coupons', ['value' => '101'] + $coupon)->assertJsonValidationErrorFor('value');
        $this->save($one->owner, '/partner/settings/coupons', $coupon)->assertOk();
        $this->save($one->owner, '/partner/settings/coupons', ['code' => 'WELCOME'] + $coupon)->assertJsonValidationErrorFor('code');
        $this->actingAs($one->owner)->get('/partner/settings')->assertOk()->assertSee('Welcome')->assertSee('10%');
    }

    public function test_every_partner_page_opens_and_no_text_is_missing(): void
    {
        $one = $this->shop();
        $order = $this->webOrder($one, [$one->rice => 1]);
        foreach (['orders', 'orders/new', "orders/$order", 'customers', "customers/$one->customer", 'products', 'prices', 'suppliers', "suppliers/$one->supplier1", 'own-store', 'team', 'settings', 'dispatch', 'trips', 'dues', "dues/$one->customer", 'payables', "payables/$one->supplier1"] as $url) {
            $html = $this->actingAs($one->owner)->get("/partner/$url")->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\bui\.[a-z_.]+/', $html, $url);
            $this->assertDoesNotMatchRegularExpression('/[০-৯]/u', $html, "$url shows Bangla digits");
        }
    }

    public function test_money_is_grouped_the_bangladeshi_way(): void
    {
        $this->assertSame(['৳0', '৳70', '৳1,720', '৳1,25,000', '৳1,00,00,000', '৳61.67', '−৳50'], array_map(taka(...), [0, 7000, 172000, 12500000, 1000000000, 6167, -5000]));
    }
}
