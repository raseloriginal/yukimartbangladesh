<?php

namespace Tests\Feature;

use App\Models\Trip;
use App\Models\User;
use App\Services\TripTotals;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Phase 2: dispatch, collection, delivery, returns, settlement, and the two examples from the document. */
class TripTest extends TestCase
{
    private function dispatchTrip(object $s, int $openingTaka, ?array $more = [], ?string $key = null, $by = null)
    {
        $orders = $this->owner()->table('orders')->where(['partner_id' => $s->partner, 'status' => 'confirmed', 'area_id' => $s->area, 'slot_id' => $s->afternoon])->get();

        return $this->save($by ?? $s->owner, '/partner/dispatch', $more + [
            'date' => now()->toDateString(), 'slot_id' => $s->afternoon, 'area_ids' => [$s->area], 'delivery_man_id' => $s->man->id, 'opening_cash' => (string) $openingTaka,
            'seen_count' => $orders->count(), 'seen_total' => $orders->sum('total'),
        ], $key);
    }

    public function test_one_trip_takes_the_orders_of_several_areas(): void
    {
        [$s, $other] = [$this->shop('1'), $this->shop('2')];
        $a = $this->ready($s, [$s->rice => 1]);
        $b = $this->ready($s, [$s->rice => 2], 0, ['area_id' => $s->areaNoCost]);
        $this->actingAs($s->owner)->get('/partner/dispatch')->assertOk()->assertSee('name="seen_count" value="1"', false); // starts with one area
        $this->get("/partner/dispatch?areas=$s->area,$s->areaNoCost,$other->area")->assertOk()->assertSee('name="seen_count" value="2"', false)->assertSee('Area A, Area B');
        $both = ['area_ids' => [$s->areaNoCost, $s->area], 'seen_count' => 2, 'seen_total' => 9000 + 16000];
        $this->dispatchTrip($s, 0, ['area_ids' => [$s->area, $other->area]])->assertNotFound(); // another partner's area
        $this->dispatchTrip($s, 0, ['seen_count' => 1] + $both)->assertUnprocessable();
        $this->dispatchTrip($s, 0, $both)->assertOk();
        $trip = $this->owner()->table('trips')->sole();
        $this->assertSame(['Area A, Area B', 2], [$trip->area_names, $this->owner()->table('orders')->where(['trip_id' => $trip->id, 'status' => 'dispatched'])->whereIn('id', [$a, $b])->count()]);
        $this->actingAs($s->man)->get('/trip')->assertOk()->assertSee('Area A, Area B');
        $this->save($s->man, "/trip/$trip->id/collect/$s->supplier1", ['quantity' => [$s->rice => 3], 'before' => [$s->rice => 0], 'price' => [$s->rice => 6200]])->assertOk();
        $this->owner()->table('trips')->update(['stage' => 'delivering']);
        $this->owner()->table('orders')->whereNotNull('trip_id')->update(['status' => 'out_for_delivery']);
        $this->actingAs($s->man)->get("/trip/$trip->id/deliveries")->assertOk()->assertSee('Area A, House 1')->assertSee('Area B, House 1');
        $this->actingAs($s->man)->get("/trip/$trip->id/orders/$b")->assertOk()->assertSee('Area B, House 1');
    }

    private function trip(object $s, int $openingTaka = 0): int
    {
        $this->dispatchTrip($s, $openingTaka)->assertOk();

        return $this->owner()->table('trips')->max('id');
    }

    private function collect(object $s, int $trip, int $point, array $quantities, array $before = [])
    {
        $prices = $this->owner()->table('supplier_products')->where('point_id', $point)->pluck('cost_price', 'product_id')->all();

        return $this->save($s->man, "/trip/$trip/collect/$point", ['quantity' => $quantities, 'before' => $before + array_fill_keys(array_keys($quantities), 0), 'price' => $prices]);
    }

    private function deliver(object $s, int $trip, int $order, int $paidTaka, int $seenTaka, ?array $taken = null, ?string $key = null)
    {
        return $this->save($s->man, "/trip/$trip/orders/$order", ['paid' => (string) $paidTaka, 'seen_total' => $seenTaka * 100] + ($taken ? ['taken' => $taken] : []), $key);
    }

    private function submit(object $s, int $trip, int $payableTaka, int $cashTaka, int $otherTaka = 0, string $why = 'রিকশা')
    {
        return $this->save($s->man, "/trip/$trip/settlement", ['other' => (string) $otherTaka, 'why' => $why, 'cash' => (string) $cashTaka, 'seen_payable' => $payableTaka * 100]);
    }

    private function customer(object $s, string $phone, string $name): int
    {
        return $this->owner()->table('customers')->insertGetId(['partner_id' => $s->partner, 'name' => $name, 'phone' => $phone, 'area_id' => $s->area, 'address' => 'x', 'landmark' => 'x']);
    }

    /** A delivered order from last week that is still not paid. */
    private function oldDue(object $s, int $customer, int $taka): int
    {
        $order = $this->webOrder($s, [$s->rice => 5], ['customer_id' => $customer, 'status' => 'delivered', 'final_total' => 37000, 'finished_at' => now()->subWeek()]);
        $this->owner()->table('customer_ledger')->insert(['partner_id' => $s->partner, 'customer_id' => $customer, 'order_id' => $order, 'amount' => $taka * 100, 'type' => 'order_due', 'entry_date' => now()->subWeek(), 'created_at' => now()->subWeek()]);

        return $order;
    }

    private function sum(string $table, array $where, string $column = 'amount'): int
    {
        return (int) $this->owner()->table($table)->where($where)->sum($column);
    }

    private function orderStatus(int $order): string
    {
        return $this->owner()->table('orders')->where('id', $order)->value('status');
    }

    private function ready(object $s, array $items, int $customer = 0, array $more = []): int
    {
        return $this->webOrder($s, $items, $more + ['status' => 'confirmed', 'customer_id' => $customer ?: $s->customer]);
    }

    public function test_example_one_from_the_document(): void
    {
        $s = $this->shop();
        $b = $this->customer($s, '01031111111', 'B');
        $c = $this->customer($s, '01032222222', 'C');
        $old = $this->oldDue($s, $s->customer, 100);
        $orderA = $this->ready($s, [$s->rice => 10]);
        $orderB = $this->ready($s, [$s->oil => 5], $b);
        $orderC = $this->ready($s, [$s->rice => 4], $c);
        $trip = $this->trip($s, 2000);

        $this->collect($s, $trip, $s->supplier1, [$s->rice => 10, $s->oil => 3])->assertOk();
        $this->collect($s, $trip, $s->supplier2, [$s->rice => 4])->assertOk();
        $this->save($s->man, "/trip/$trip/collected")->assertUnprocessable(); // 2 oil still needed
        $this->save($s->man, "/trip/$trip/outside", ['product_id' => $s->oil, 'seen_quantity' => [$s->oil => 2], 'paid' => '370'])->assertOk();
        $this->save($s->man, "/trip/$trip/collected")->assertOk();
        $this->assertSame('out_for_delivery', $this->orderStatus($orderA));

        $this->deliver($s, $trip, $orderA, 820, 820)->assertOk();
        $this->deliver($s, $trip, $orderB, 900, 970)->assertOk();
        $this->save($s->man, "/trip/$trip/orders/$orderC/cancel", ['reason' => 'nobody_home'])->assertOk();
        $this->submit($s, $trip, 3300, 3280, 50)->assertUnprocessable(); // rice not returned yet
        $this->save($s->man, "/trip/$trip/returns", ['seen' => [$s->rice => 4, $s->oil => 0], 'quantity' => [$s->rice => [$s->supplier1 => 0, $s->supplier2 => 4]]])->assertOk();
        $this->submit($s, $trip, 3300, 3280, 50)->assertOk();

        $x = $this->owner()->table('settlements')->first();
        $this->assertSame([199000, 169000, 30000, 7000, 10000, 172000, 42000, 330000, 2000],
            [$x->ordered_value, $x->delivered_value, $x->returned_value, $x->new_due, $x->old_due, $x->collection, $x->expenses, $x->payable, $x->difference]);
        $this->assertSame(17500, $x->delivered_value - $x->goods_cost);
        $this->assertSame(114500, $this->sum('supplier_ledger', ['point_id' => $s->supplier1]));
        $this->assertSame(0, $this->sum('supplier_ledger', ['point_id' => $s->supplier2]));
        $this->assertSame(0, $this->sum('customer_ledger', ['order_id' => $old]));
        $this->assertSame(7000, $this->sum('customer_ledger', ['customer_id' => $b]));

        // Nothing goes on his balance until the partner confirms.
        $this->assertSame(0, $this->sum('delivery_man_ledger', []));
        $this->actingAs($s->owner)->get("/partner/trips/$trip")->assertOk()->assertSee('৳3,300')->assertSee('৳175')->assertSee('৳20');
        $this->actingAs($s->man)->get("/trip/$trip/settlement")->assertOk()->assertDontSee('৳175');
        $this->save($s->owner, "/partner/trips/$trip/confirm", ['seen_payable' => 330000, 'seen_cash' => 328000])->assertOk();
        $this->assertSame(2000, $this->sum('delivery_man_ledger', ['delivery_man_id' => $s->man->id]));
        $this->assertSame('closed', $this->owner()->table('trips')->value('stage'));
    }

    public function test_example_two_from_the_document(): void
    {
        $s = $this->shop();
        $this->oldDue($s, $s->customer, 100);
        $order = $this->ready($s, [$s->rice => 10]);
        $trip = $this->trip($s);
        $this->collect($s, $trip, $s->supplier1, [$s->rice => 10])->assertOk();
        $this->save($s->man, "/trip/$trip/collected")->assertOk();
        $this->deliver($s, $trip, $order, 500, 610, [$s->rice => 7])->assertOk();
        $this->save($s->man, "/trip/$trip/returns", ['seen' => [$s->rice => 3], 'quantity' => [$s->rice => [$s->supplier1 => 3]]])->assertOk();
        $this->submit($s, $trip, 500, 500)->assertOk();

        $row = $this->owner()->table('orders')->find($order);
        $this->assertSame(['partially_delivered', 51000], [$row->status, $row->final_total]);
        $x = $this->owner()->table('settlements')->first();
        $this->assertSame([72000, 51000, 21000, 1000, 0, 50000, 50000, 0], [$x->ordered_value, $x->delivered_value, $x->returned_value, $x->new_due, $x->old_due, $x->collection, $x->payable, $x->difference]);
        $this->assertSame(11000, $this->sum('customer_ledger', ['customer_id' => $s->customer]));
        $this->assertSame(43400, $this->sum('supplier_ledger', ['point_id' => $s->supplier1]));
        $this->assertSame(7600, $x->delivered_value - $x->goods_cost);
    }

    public function test_later_orders_go_to_a_second_trip_and_two_people_never_send_the_same_order(): void
    {
        $s = $this->shop();
        $first = $this->ready($s, [$s->rice => 1]);
        $trip = $this->trip($s); // 9:00, the 16:00 slot is still open: allowed
        $this->dispatchTrip($s, 0, ['seen_count' => 1, 'seen_total' => 9000])->assertUnprocessable()->assertJson(['message' => t('errors.nothing_to_send')]);
        $second = $this->ready($s, [$s->rice => 2]);
        $this->dispatchTrip($s, 100, ['seen_total' => 5])->assertUnprocessable(); // the page showed something else
        $next = $this->trip($s);
        $this->assertNotSame($trip, $next);
        $this->assertSame([$trip, $next], [$this->owner()->table('orders')->where('id', $first)->value('trip_id'), $this->owner()->table('orders')->where('id', $second)->value('trip_id')]);
        $this->ready($s, [$s->rice => 3]);
        $this->dispatchTrip($s, 0)->assertUnprocessable()->assertJsonValidationErrorFor('delivery_man_id'); // two open trips already
    }

    public function test_opening_cash_records_who_entered_it_and_only_the_partner_adds_more(): void
    {
        $s = $this->shop();
        $this->ready($s, [$s->rice => 1]);
        $this->actingAs($s->staff)->get('/partner/dispatch')->assertOk()->assertSee('Area A');
        $this->dispatchTrip($s, 500, by: $s->staff)->assertOk();
        $trip = $this->owner()->table('trips')->value('id');
        $this->save($s->staff, "/partner/trips/$trip/cash", ['amount' => '100'])->assertForbidden();
        $this->save($s->owner, "/partner/trips/$trip/cash", ['amount' => '১০০'])->assertOk();
        $this->assertSame([['opening', 50000, 'staff'], ['added', 10000, 'partner']],
            $this->owner()->table('trip_cash_entries')->orderBy('id')->get()->map(fn ($r) => [$r->kind, $r->amount, $r->user_role])->all());
        $this->asDb($s->owner);
        $this->assertSame(60000, TripTotals::of(Trip::first())->opening);
    }

    public function test_a_hundred_units_come_from_three_places_and_never_more_than_needed(): void
    {
        $s = $this->shop();
        $third = $this->owner()->table('collection_points')->insertGetId(['partner_id' => $s->partner, 'kind' => 'supplier', 'name' => 'S3', 'phone' => '01022222222', 'lat' => 24.3, 'lng' => 88.6]);
        $this->owner()->table('supplier_products')->insert(['partner_id' => $s->partner, 'product_id' => $s->rice, 'point_id' => $third, 'cost_price' => 6100]);
        $this->ready($s, [$s->rice => 100]);
        $trip = $this->trip($s);
        $this->collect($s, $trip, $s->supplier1, [$s->rice => 25])->assertOk();
        $this->collect($s, $trip, $s->supplier2, [$s->rice => 50])->assertOk();
        $this->collect($s, $trip, $third, [$s->rice => 26])->assertJsonValidationErrorFor("quantity.$s->rice");
        $this->collect($s, $trip, $third, [$s->rice => 25])->assertOk();
        $this->save($s->man, "/trip/$trip/collected")->assertOk();
        $this->assertSame(25 * 6200 + 50 * 6300 + 25 * 6100, $this->sum('supplier_ledger', []));
    }

    public function test_a_cost_price_changed_meanwhile_is_refused_and_old_collections_keep_theirs(): void
    {
        $s = $this->shop();
        $this->ready($s, [$s->rice => 10]);
        $trip = $this->trip($s);
        $this->collect($s, $trip, $s->supplier1, [$s->rice => 5])->assertOk();
        $this->owner()->table('supplier_products')->where(['point_id' => $s->supplier1, 'product_id' => $s->rice])->update(['cost_price' => 6500]);
        $this->save($s->man, "/trip/$trip/collect/$s->supplier1", ['quantity' => [$s->rice => 10], 'before' => [$s->rice => 5], 'price' => [$s->rice => 6200]])->assertUnprocessable();
        $this->collect($s, $trip, $s->supplier1, [$s->rice => 10], [$s->rice => 5])->assertOk();
        $this->assertSame(5 * 6200 + 5 * 6500, $this->sum('supplier_ledger', []));
        // Handing 7 back: the 5 dearer ones first, then 2 of the older price.
        $this->collect($s, $trip, $s->supplier1, [$s->rice => 3], [$s->rice => 10])->assertOk();
        $this->assertSame(3 * 6200, $this->sum('supplier_ledger', []));
    }

    public function test_the_own_store_gives_its_oldest_lot_first_and_takes_returns_back_into_it(): void
    {
        $s = $this->shop();
        $lot = fn (int $n, int $cost, int $ago) => $this->owner()->table('lots')->insertGetId(['partner_id' => $s->partner, 'point_id' => $s->store, 'product_id' => $s->rice,
            'quantity' => $n, 'remaining' => $n, 'total_cost' => $cost, 'remaining_cost' => $cost, 'bought_on' => now()->subDays($ago)]);
        $new = $lot(10, 61000, 1);
        $old = $lot(3, 10000, 9); // ৳100 for 3 does not divide evenly
        $order = $this->ready($s, [$s->rice => 5]);
        $trip = $this->trip($s, 0);
        $this->collect($s, $trip, $s->store, [$s->rice => 5])->assertOk();
        $left = fn (int $id) => (array) $this->owner()->table('lots')->where('id', $id)->first(['remaining', 'remaining_cost']);
        $this->assertSame(['remaining' => 0, 'remaining_cost' => 0], $left($old));
        $this->assertSame(['remaining' => 8, 'remaining_cost' => 48800], $left($new));
        $this->assertSame(0, $this->sum('supplier_ledger', []));
        $this->save($s->man, "/trip/$trip/collected")->assertOk();
        $this->save($s->man, "/trip/$trip/orders/$order/cancel", ['reason' => 'no_answer'])->assertOk();
        $this->save($s->man, "/trip/$trip/returns", ['seen' => [$s->rice => 5], 'quantity' => [$s->rice => [$s->store => 5]]])->assertOk();
        $this->assertSame(['remaining' => 3, 'remaining_cost' => 10000], $left($old));
        $this->assertSame(['remaining' => 10, 'remaining_cost' => 61000], $left($new));
        $this->submit($s, $trip, 0, 0)->assertOk();
        $this->assertSame(0, $this->owner()->table('settlements')->value('goods_cost'));
    }

    public function test_when_an_order_shrinks_supplier_units_go_back_first_and_the_outside_expense_stays(): void
    {
        $s = $this->shop();
        $big = $this->ready($s, [$s->oil => 5]);
        $small = $this->ready($s, [$s->oil => 1]);
        $trip = $this->trip($s, 1000);
        $this->collect($s, $trip, $s->supplier1, [$s->oil => 3])->assertOk();
        $this->save($s->man, "/trip/$trip/outside", ['product_id' => $s->oil, 'seen_quantity' => [$s->oil => 3], 'paid' => '500'])->assertOk();

        // The partner cancels while he is still collecting: the order leaves the trip and its totals.
        $this->save($s->staff, "/partner/orders/$big/cancel")->assertUnprocessable();
        $this->save($s->owner, "/partner/orders/$big/cancel")->assertOk();
        $this->assertNull($this->owner()->table('orders')->where('id', $big)->value('trip_id'));
        $this->save($s->man, "/trip/$trip/collected")->assertUnprocessable()->assertJson(['message' => t('errors.hand_back_first')]);
        $this->collect($s, $trip, $s->supplier1, [$s->oil => 0], [$s->oil => 3])->assertOk();
        $this->assertSame(0, $this->sum('supplier_ledger', []));
        $this->save($s->man, "/trip/$trip/collected")->assertOk();
        $this->deliver($s, $trip, $small, 210, 210)->assertOk();

        // 1 of the 3 outside units was sold. 2 go to the own store as a new lot at the price paid.
        $this->save($s->man, "/trip/$trip/returns", ['seen' => [$s->oil => 2]])->assertOk();
        $lot = $this->owner()->table('lots')->first();
        $this->assertSame([$s->store, 2, 33333, 'outside_return'], [$lot->point_id, $lot->remaining, $lot->total_cost, $lot->source]);
        $this->submit($s, $trip, 710, 710)->assertOk();
        $x = $this->owner()->table('settlements')->first();
        $this->assertSame([50000, 16667, 21000], [$x->expenses, $x->goods_cost, $x->ordered_value]);

        // He typed the wrong price. The correction reaches the lot too.
        $this->save($s->man, "/trip/$trip/settlement/withdraw")->assertOk();
        $this->save($s->man, "/trip/$trip/outside/$s->oil", ['paid' => '600'])->assertOk();
        $this->assertSame([40000, 2], [$this->sum('lots', [], 'remaining_cost'), $this->sum('lots', [], 'remaining')]);
        $this->submit($s, $trip, 710, 610)->assertUnprocessable();
        $this->submit($s, $trip, 610, 610)->assertOk();
    }

    public function test_leftover_outside_units_are_kept_by_the_partner_when_there_is_no_store(): void
    {
        $s = $this->shop();
        $this->owner()->table('collection_points')->where('id', $s->store)->delete();
        $order = $this->ready($s, [$s->oil => 2]);
        $trip = $this->trip($s, 400);
        $this->save($s->man, "/trip/$trip/outside", ['product_id' => $s->oil, 'seen_quantity' => [$s->oil => 2], 'paid' => '370'])->assertOk();
        $this->save($s->man, "/trip/$trip/collected")->assertOk();
        $this->save($s->man, "/trip/$trip/orders/$order/cancel", ['reason' => 'other'])->assertOk();
        $this->save($s->man, "/trip/$trip/returns", ['seen' => [$s->oil => 2]])->assertOk();
        $row = $this->owner()->table('returns')->first();
        $this->assertSame([null, 2, 37000, true], [$row->point_id, $row->quantity, $row->cost, $row->outside]);
        $this->assertSame(0, $this->owner()->table('lots')->count());
    }

    public function test_free_delivery_stays_free_and_a_coupon_is_lost_when_less_is_taken(): void
    {
        $s = $this->shop();
        $free = $this->ready($s, [$s->rice => 15], more: ['delivery_cost' => 0]);
        $b = $this->customer($s, '01031111111', 'B');
        $coupon = $this->ready($s, [$s->rice => 10], $b, ['discount' => 5000, 'coupon_code' => 'x', 'coupon_type' => 'fixed', 'coupon_value' => 5000, 'coupon_min' => 50000]);
        $trip = $this->trip($s);
        $this->collect($s, $trip, $s->supplier1, [$s->rice => 25])->assertOk();
        $this->save($s->man, "/trip/$trip/collected")->assertOk();
        $this->deliver($s, $trip, $free, 70, 70, [$s->rice => 1])->assertOk();         // below the minimum now, still free
        $this->actingAs($s->man)->get("/trip/$trip/orders/$coupon/less")->assertOk()->assertSee('কুপনের ছাড় বাদ');
        $this->deliver($s, $trip, $coupon, 580, 580, [$s->rice => 8])->assertOk();      // 8 × 70 + 20, no discount
        $this->save($s->man, "/trip/$trip/returns", ['seen' => [$s->rice => 16], 'quantity' => [$s->rice => [$s->supplier1 => 16]]])->assertOk();
        $this->submit($s, $trip, 650, 650)->assertOk();
        $x = $this->owner()->table('settlements')->first();
        $this->assertSame([105000 + 67000, 5000, 65000, 98000 + 14000], [$x->ordered_value, $x->lost_discount, $x->delivered_value, $x->returned_value]);
    }

    public function test_the_door_checks_quantities_and_amounts(): void
    {
        $s = $this->shop();
        $order = $this->ready($s, [$s->rice => 10]);
        $trip = $this->trip($s);
        $this->deliver($s, $trip, $order, 720, 720)->assertUnprocessable(); // still collecting
        $this->collect($s, $trip, $s->supplier1, [$s->rice => 10])->assertOk();
        $this->save($s->man, "/trip/$trip/collected")->assertOk();
        $this->deliver($s, $trip, $order, 721, 720)->assertJsonValidationErrorFor('paid');
        $this->deliver($s, $trip, $order, 100, 100)->assertUnprocessable();
        $this->deliver($s, $trip, $order, 0, 20, [$s->rice => 0])->assertUnprocessable();
        $this->deliver($s, $trip, $order, 0, 790, [$s->rice => 11])->assertJsonValidationErrorFor("taken.$s->rice");
        $this->save($s->man, "/trip/$trip/orders/$order/cancel", ['reason' => ''])->assertJsonValidationErrorFor('reason');
        $this->assertSame('out_for_delivery', $this->orderStatus($order));

        $key = (string) Str::uuid(); // a double tap on Deliver
        $this->deliver($s, $trip, $order, 700, 720, key: $key)->assertOk();
        $this->deliver($s, $trip, $order, 700, 720, key: $key)->assertOk();
        $this->deliver($s, $trip, $order, 700, 720)->assertUnprocessable();
        $this->assertSame(70000, $this->sum('order_payments', []));
        $this->assertSame(2000, $this->sum('customer_ledger', []));
    }

    public function test_a_wrong_payment_is_corrected_with_new_entries_and_older_dues_come_back(): void
    {
        $s = $this->shop();
        $old = $this->oldDue($s, $s->customer, 100);
        $older = $old;
        $second = $this->oldDue($s, $s->customer, 50);
        $order = $this->ready($s, [$s->rice => 10]);
        $trip = $this->trip($s);
        $this->collect($s, $trip, $s->supplier1, [$s->rice => 10])->assertOk();
        $this->save($s->man, "/trip/$trip/collected")->assertOk();
        $this->deliver($s, $trip, $order, 840, 870)->assertOk(); // 720 here, then 100 oldest, then 20
        $this->assertSame([0, 0, 3000], [$this->sum('customer_ledger', ['order_id' => $order]), $this->sum('customer_ledger', ['order_id' => $older]), $this->sum('customer_ledger', ['order_id' => $second])]);

        $fix = fn (int $taka) => $this->save($s->man, "/trip/$trip/orders/$order/payment", ['paid' => (string) $taka, 'seen_total' => 87000]);
        $fix(700)->assertOk();
        $this->assertSame([2000, 10000, 5000], [$this->sum('customer_ledger', ['order_id' => $order]), $this->sum('customer_ledger', ['order_id' => $older]), $this->sum('customer_ledger', ['order_id' => $second])]);
        $fix(870)->assertOk();
        $this->assertSame(0, $this->sum('customer_ledger', []));
        $this->assertSame([87000, 72000, 15000], [$this->sum('order_payments', []), $this->sum('order_payments', [], 'for_order'), $this->sum('order_payments', [], 'for_old_due')]);
        $fix(871)->assertJsonValidationErrorFor('paid');
        $this->submit($s, $trip, 870, 870)->assertOk();
        $fix(1)->assertUnprocessable(); // handed in; he has to take it back first
    }

    public function test_a_payment_the_partner_already_received_is_not_counted_twice_in_a_correction(): void
    {
        $s = $this->shop();
        $order = $this->ready($s, [$s->rice => 10]);
        $trip = $this->trip($s);
        $this->collect($s, $trip, $s->supplier1, [$s->rice => 10])->assertOk();
        $this->save($s->man, "/trip/$trip/collected")->assertOk();
        $this->deliver($s, $trip, $order, 650, 720)->assertOk();
        $this->save($s->owner, "/partner/dues/$s->customer", ['amount' => '70', 'date' => now()->toDateString()])->assertOk();
        $this->save($s->man, "/trip/$trip/orders/$order/payment", ['paid' => '720', 'seen_total' => 72000])->assertUnprocessable();
        $this->save($s->man, "/trip/$trip/orders/$order/payment", ['paid' => '600', 'seen_total' => 65000])->assertOk();
        $this->assertSame(5000, $this->sum('customer_ledger', []));
    }

    public function test_returns_can_be_corrected_and_never_exceed_what_a_place_gave(): void
    {
        $s = $this->shop();
        $order = $this->ready($s, [$s->rice => 10]);
        $trip = $this->trip($s);
        $this->collect($s, $trip, $s->supplier1, [$s->rice => 6])->assertOk();
        $this->collect($s, $trip, $s->supplier2, [$s->rice => 4])->assertOk();
        $this->save($s->man, "/trip/$trip/collected")->assertOk();
        $this->deliver($s, $trip, $order, 370, 370, [$s->rice => 5])->assertOk();
        $give = fn (int $a, int $b) => $this->save($s->man, "/trip/$trip/returns", ['seen' => [$s->rice => 5], 'quantity' => [$s->rice => [$s->supplier1 => $a, $s->supplier2 => $b]]]);
        $give(0, 5)->assertJsonValidationErrorFor("quantity.$s->rice.$s->supplier2");
        $give(1, 1)->assertUnprocessable();
        $give(1, 4)->assertOk();
        $this->assertSame([31000, 0], [$this->sum('supplier_ledger', ['point_id' => $s->supplier1]), $this->sum('supplier_ledger', ['point_id' => $s->supplier2])]);
        $give(5, 0)->assertOk();
        $this->assertSame([6200, 25200], [$this->sum('supplier_ledger', ['point_id' => $s->supplier1]), $this->sum('supplier_ledger', ['point_id' => $s->supplier2])]);
    }

    public function test_over_is_kept_apart_and_corrected_with_a_note(): void
    {
        $s = $this->shop();
        $trip = $this->quickTrip($s, 100);
        $this->submit($s, $trip, 190, 200)->assertOk();
        $this->owner()->table('delivery_man_ledger')->insert(['partner_id' => $s->partner, 'delivery_man_id' => $s->man->id, 'amount' => 5000, 'type' => 'short', 'entry_date' => now()]);
        $this->save($s->owner, "/partner/trips/$trip/confirm", ['seen_payable' => 19000, 'seen_cash' => 20000])->assertOk();
        $this->assertSame(1000, $this->sum('extra_cash_ledger', ['delivery_man_id' => $s->man->id, 'trip_id' => $trip]));
        $this->assertSame(5000, $this->sum('delivery_man_ledger', [])); // not lowered by the extra
        $this->actingAs($s->owner)->get('/partner/trips')->assertSee('বেশি ৳10');
        $this->save($s->owner, "/partner/trips/$trip/extra", ['amount' => '10'])->assertJsonValidationErrorFor('note');
        $this->save($s->owner, "/partner/trips/$trip/extra", ['amount' => '11', 'note' => 'x'])->assertJsonValidationErrorFor('amount');
        $this->save($s->owner, "/partner/trips/$trip/extra", ['amount' => '10', 'note' => 'গ্রাহকের টাকা'])->assertOk();
        $this->assertSame(0, $this->sum('extra_cash_ledger', []));

        $this->save($s->owner, "/partner/team/{$s->man->id}/received", ['amount' => '51'])->assertJsonValidationErrorFor('amount');
        $this->save($s->owner, "/partner/team/{$s->man->id}/received", ['amount' => '30'])->assertOk();
        $this->assertSame(2000, $this->sum('delivery_man_ledger', []));
    }

    /** One rice order, delivered and fully paid (৳90). */
    private function quickTrip(object $s, int $opening): int
    {
        $order = $this->ready($s, [$s->rice => 1]);
        $trip = $this->trip($s, $opening);
        $this->collect($s, $trip, $s->supplier1, [$s->rice => 1])->assertOk();
        $this->save($s->man, "/trip/$trip/collected")->assertOk();
        $this->deliver($s, $trip, $order, 90, 90)->assertOk();

        return $trip;
    }

    public function test_a_declined_settlement_is_sent_again_and_a_confirmed_one_is_locked(): void
    {
        $s = $this->shop();
        $trip = $this->quickTrip($s, 100);
        $this->submit($s, $trip, 190, 170)->assertOk();
        $this->save($s->owner, "/partner/trips/$trip/decline", ['note' => ''])->assertJsonValidationErrorFor('note');
        $this->save($s->owner, "/partner/trips/$trip/decline", ['note' => 'আবার গুনুন'])->assertOk();
        $this->actingAs($s->man)->get("/trip/$trip/settlement")->assertOk()->assertSee('আবার গুনুন');
        $this->submit($s, $trip, 180, 180, 10, 'রিকশা')->assertOk();
        $this->save($s->owner, "/partner/trips/$trip/confirm", ['seen_payable' => 19000, 'seen_cash' => 17000])->assertUnprocessable(); // an old page
        $this->save($s->owner, "/partner/trips/$trip/confirm", ['seen_payable' => 18000, 'seen_cash' => 18000])->assertOk();
        $this->assertSame(['submitted', 'declined', 'submitted', 'confirmed'], $this->owner()->table('settlement_events')->orderBy('id')->pluck('event')->all());

        $this->submit($s, $trip, 180, 100)->assertNotFound(); // a closed trip is no longer his
        $this->save($s->owner, "/partner/trips/$trip/decline", ['note' => 'x'])->assertUnprocessable();
        $this->save($s->owner, "/partner/trips/$trip/cash", ['amount' => '5'])->assertUnprocessable();
        $this->expectExceptionMessage('locked');
        $this->owner()->table('settlements')->update(['cash_in_hand' => 1]);
    }

    public function test_he_cannot_hand_in_more_expenses_than_money(): void
    {
        $s = $this->shop();
        $trip = $this->quickTrip($s, 0);
        $this->submit($s, $trip, -10, 0, 100)->assertUnprocessable()->assertJson(['message' => t('errors.expenses_too_high')]);
        $this->assertSame(0, $this->owner()->table('trip_expenses')->count()); // refused as a whole
    }

    public function test_money_pages_receive_and_pay_within_limits(): void
    {
        $s = $this->shop();
        $a = $this->oldDue($s, $s->customer, 100);
        $b = $this->oldDue($s, $s->customer, 50);
        $today = now()->toDateString();
        $this->actingAs($s->owner)->get("/partner/dues/$s->customer")->assertOk()->assertSee('৳150');
        $this->save($s->owner, "/partner/dues/$s->customer", ['amount' => '151', 'date' => $today])->assertJsonValidationErrorFor('amount');
        $this->save($s->owner, "/partner/dues/$s->customer", ['amount' => '120', 'date' => now()->addDay()->toDateString()])->assertJsonValidationErrorFor('date');
        $this->save($s->owner, "/partner/dues/$s->customer", ['amount' => '120', 'date' => $today, 'note' => 'দোকানে'])->assertOk();
        $this->assertSame([0, 3000], [$this->sum('customer_ledger', ['order_id' => $a]), $this->sum('customer_ledger', ['order_id' => $b])]);

        $add = fn (int $amount, string $type, string $date) => $this->owner()->table('supplier_ledger')->insert(['partner_id' => $s->partner, 'point_id' => $s->supplier1, 'amount' => $amount, 'type' => $type, 'entry_date' => $date, 'product_id' => $s->rice, 'quantity' => 1]);
        $add(86000, 'collected', now()->subDay()->toDateString());
        $add(114500, 'collected', $today);
        $this->actingAs($s->owner)->get("/partner/payables/$s->supplier1")->assertOk()->assertSee('৳860')->assertSee('৳1,145')->assertSee('৳2,005');
        $this->save($s->owner, "/partner/payables/$s->supplier1", ['amount' => '2006', 'date' => $today])->assertJsonValidationErrorFor('amount');
        $this->save($s->owner, "/partner/payables/$s->supplier1", ['amount' => '900', 'date' => $today])->assertOk();
        $this->actingAs($s->owner)->get('/partner/payables')->assertSee('৳1,105'); // the older part is paid first
        foreach (["/partner/dues/$s->customer", "/partner/payables/$s->supplier1", "/partner/team/{$s->man->id}/received"] as $url) {
            $this->save($s->staff, $url, ['amount' => '1', 'date' => $today])->assertForbidden();
        }
    }

    public function test_a_delivery_man_reaches_only_his_own_open_trips(): void
    {
        $s = $this->shop();
        $other = $this->owner()->table('users')->insertGetId(['role' => 'delivery_man', 'partner_id' => $s->partner, 'name' => 'x', 'phone' => '01012999999', 'password' => 'x']);
        $other = User::on('owner')->find($other)->setConnection('pgsql');
        $stranger = $this->shop('2');
        $order = $this->ready($s, [$s->rice => 1]);
        $trip = $this->trip($s, 100);
        foreach ([$other, $stranger->man] as $man) {
            foreach (['collect', 'collected', 'deliveries', "orders/$order", 'settlement'] as $page) {
                $this->actingAs($man)->get("/trip/$trip/$page")->assertNotFound();
            }
            $this->save($man, "/trip/$trip/collect/$s->supplier1", ['quantity' => [$s->rice => 1], 'before' => [$s->rice => 0]])->assertNotFound();
            $this->asDb($man);
            foreach (['orders', 'order_items', 'customers', 'trip_cash_entries', 'supplier_products', 'customer_ledger'] as $table) {
                $this->assertSame(0, \DB::table($table)->count(), $table);
            }
        }
        // He sees cost prices only while collecting, and never what the partner owes.
        $this->asDb($s->man);
        $this->assertSame(2, \DB::table('supplier_products')->count()); // rice only, not oil
        $this->assertSame(0, \DB::table('supplier_ledger')->count());
        $this->collect($s, $trip, $s->supplier1, [$s->rice => 1])->assertOk();
        $this->save($s->man, "/trip/$trip/collected")->assertOk();
        $this->asDb($s->man);
        $this->assertSame(0, \DB::table('supplier_products')->count());
        foreach ([['orders', ['total' => 1]], ['customers', ['name' => 'x']], ['trips', ['stage' => 'closed']], ['order_items', ['price' => 1]]] as [$table, $change]) {
            try {
                \DB::table($table)->update($change);
                $this->fail("$table could be changed");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->deliver($s, $trip, $order, 90, 90)->assertOk();
        $this->submit($s, $trip, 190, 190)->assertOk();
        $this->save($s->owner, "/partner/trips/$trip/confirm", ['seen_payable' => 19000, 'seen_cash' => 19000])->assertOk();
        $this->asDb($s->man);
        $this->assertSame(0, \DB::table('customers')->count());
        $this->actingAs($s->man)->get("/trip/$trip/settlement")->assertRedirect('/trip');
    }

    public function test_every_trip_page_opens_and_no_text_is_missing(): void
    {
        $s = $this->shop();
        [$a, $b, $c] = [$this->ready($s, [$s->rice => 5]), $this->ready($s, [$s->oil => 2]), $this->ready($s, [$s->rice => 1])];
        $trip = $this->trip($s, 500);
        $open = function (string ...$pages) use ($s, $trip) {
            foreach ($pages as $page) {
                [$by, $url] = str_starts_with($page, '/partner') ? [$s->owner, $page] : [$s->man, $page ? "/trip/$trip/$page" : '/trip'];
                $html = $this->actingAs($by)->get($url)->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/\bui\.[a-z_.]+/', $html, $url);
                $this->assertDoesNotMatchRegularExpression('/[০-৯]/u', $html, "$url shows Bangla digits");
            }
        };
        $open('', 'collect', 'outside', 'collected', '/partner/trips', '/partner/orders', "/partner/orders/$a", "/partner/customers/$s->customer");
        $this->collect($s, $trip, $s->supplier1, [$s->rice => 6])->assertOk();
        $this->save($s->man, "/trip/$trip/outside", ['product_id' => $s->oil, 'seen_quantity' => [$s->oil => 2], 'paid' => '400'])->assertOk();
        $open('collect', 'collected');
        $this->save($s->man, "/trip/$trip/collected")->assertOk();
        $open('deliveries', "orders/$a", "orders/$a/less", "orders/$a/cancel");
        $this->deliver($s, $trip, $a, 100, 230, [$s->rice => 3])->assertOk();
        $this->save($s->man, "/trip/$trip/orders/$b/cancel", ['reason' => 'other'])->assertOk();
        $this->deliver($s, $trip, $c, 90, 90)->assertUnprocessable(); // the first order's due is asked for too
        $this->deliver($s, $trip, $c, 90, 220)->assertOk();
        $open('deliveries', "orders/$a", "orders/$b", 'returns');
        $this->save($s->man, "/trip/$trip/returns", ['seen' => [$s->rice => 2, $s->oil => 2], 'quantity' => [$s->rice => [$s->supplier1 => 2]]])->assertOk();
        $open('returns', 'settlement', "/partner/dues/$s->customer");
        $this->submit($s, $trip, 290, 290)->assertOk();
        $open('settlement', "/partner/trips/$trip", '/partner/trips');
        $this->save($s->owner, "/partner/trips/$trip/decline", ['note' => 'x'])->assertOk();
        $open('settlement', 'settlement?edit=1', '/partner/trips');
        $this->submit($s, $trip, 290, 300)->assertOk();
        $this->save($s->owner, "/partner/trips/$trip/confirm", ['seen_payable' => 29000, 'seen_cash' => 30000])->assertOk();
        $open('', "/partner/trips/$trip", '/partner/trips', "/partner/orders/$a", "/partner/payables/$s->supplier1");
    }

    public function test_a_changed_form_is_never_answered_with_the_result_of_the_first_one(): void
    {
        $s = $this->shop();
        $this->oldDue($s, $s->customer, 100);
        $key = (string) Str::uuid(); // the reply to ৳30 got lost, and the partner typed ৳40 instead
        $pay = fn (int $taka) => $this->save($s->owner, "/partner/dues/$s->customer", ['amount' => (string) $taka, 'date' => now()->toDateString()], $key);
        $pay(30)->assertOk();
        $pay(30)->assertOk();
        $pay(40)->assertUnprocessable()->assertJson(['message' => t('errors.already_saved')]);
        $this->assertSame(7000, $this->sum('customer_ledger', []));
    }

    public function test_saving_a_location_at_the_door(): void
    {
        $s = $this->shop();
        $b = $this->customer($s, '01031111111', 'B');
        $same = $this->ready($s, [$s->rice => 1], $b, ['address' => 'x', 'landmark' => 'x']);
        $differs = $this->ready($s, [$s->rice => 1], $s->customer, ['address' => 'নতুন বাসা']);
        $trip = $this->trip($s);
        $this->collect($s, $trip, $s->supplier1, [$s->rice => 2])->assertOk();
        $this->save($s->man, "/trip/$trip/collected")->assertOk();
        $this->save($s->man, "/trip/$trip/orders/$same/location", ['lat' => 24.5, 'lng' => 88.5])->assertOk();
        $this->save($s->man, "/trip/$trip/orders/$differs/location", ['lat' => 24.5, 'lng' => 88.5])->assertOk();
        $lat = fn (string $table, int $id) => (float) $this->owner()->table($table)->where('id', $id)->value('lat');
        $this->assertSame([24.5, 24.5, 24.38], [$lat('customers', $b), $lat('orders', $differs), $lat('customers', $s->customer)]);
    }
}
