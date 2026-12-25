<?php

namespace Tests\Feature;

use App\Support\DbUser;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SeparationTest extends TestCase
{
    private const OPEN = ['migrations', 'sessions', 'cache', 'cache_locks'];

    public function test_every_business_table_has_row_level_security_and_the_website_role_cannot_escape_it(): void
    {
        $open = $this->owner()->table('pg_tables')->where('schemaname', 'public')->where('rowsecurity', false)->pluck('tablename')->sort()->values()->all();
        $this->assertSame(['cache', 'cache_locks', 'migrations', 'sessions'], $open);

        $role = DB::selectOne("SELECT rolsuper, rolbypassrls, (SELECT count(*) FROM pg_tables WHERE tableowner = 'yukimart_app') AS owns FROM pg_roles WHERE rolname = current_user");
        $this->assertFalse($role->rolsuper);
        $this->assertFalse($role->rolbypassrls);
        $this->assertSame(0, $role->owns);
    }

    public function test_nobody_reads_nothing_without_a_login(): void
    {
        $this->shop();
        $this->asDb(null);
        foreach ($this->tables() as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
    }

    public function test_a_visitor_reads_only_one_shops_catalogue_and_writes_nothing(): void
    {
        [$one, $two] = [$this->shop('1'), $this->shop('2')];
        $this->phoneOrder($one, [$one->rice => 1], 9000)->assertOk();
        $this->fillEmptyTables($one);
        $this->owner()->table('products')->where('id', $one->oil)->update(['active' => false]);

        DbUser::visitor('partner-1');
        $open = ['partners' => 1, 'areas' => 1, 'slots' => 2, 'categories' => 1, 'products' => 1]; // not the area without a cost, not the hidden product
        foreach ($this->tables() as $table) {
            $this->assertSame($open[$table] ?? 0, DB::table($table)->where($table === 'partners' ? 'id' : ($table === 'idempotency_keys' ? 'user_id' : 'partner_id'), '<>', 0)->count(), $table);
        }
        $this->assertSame([$one->partner], DB::table('products')->pluck('partner_id')->all());
        $this->assertSame(0, DB::table('products')->update(['selling_price' => 1]));
        $this->assertRefused(fn () => DB::table('customers')->insert(['partner_id' => $one->partner, 'name' => 'x', 'phone' => '01099999999', 'area_id' => $one->area, 'address' => 'x', 'landmark' => 'x']));
        $this->assertSame([], DB::select('SELECT app.shop_orders(?)', [$two->customerPhone]));

        // Without a shop, or logged in, the visitor's doors stay shut.
        DbUser::set($one->staff->id);
        $this->assertSame([], DB::select('SELECT app.shop_orders(?)', [$one->customerPhone]));
        $this->asDb(null);
        $this->assertRefused(fn () => DB::select("SELECT app.shop_place('{}')"));
        $this->assertRefused(fn () => DB::select('SELECT app.order_card(NULL)'));
    }

    public function test_a_partner_reads_only_their_own_rows_in_every_table(): void
    {
        [$one, $two] = [$this->shop('1'), $this->shop('2')];
        $this->phoneOrder($one, [$one->rice => 1], 9000)->assertOk();
        $this->phoneOrder($two, [$two->rice => 1], 9000)->assertOk();
        $this->fillEmptyTables($two);

        $this->asDb($one->owner);
        foreach ($this->tables() as $table) {
            if ($table === 'idempotency_keys') {
                $this->assertSame([$one->owner->id], DB::table($table)->distinct()->pluck('user_id')->all());

                continue;
            }
            $column = $table === 'partners' ? 'id' : 'partner_id';
            $this->assertSame(0, DB::table($table)->where($column, '<>', $one->partner)->count(), "$table leaks");
            $this->assertGreaterThan(0, $this->owner()->table($table)->where($column, $two->partner)->count(), "$table was not really tested");
        }
    }

    public function test_a_partner_cannot_open_or_change_another_partners_records(): void
    {
        [$one, $two] = [$this->shop('1'), $this->shop('2')];
        $order = $this->webOrder($two, [$two->rice => 1]);

        foreach (["orders/$order", "customers/$two->customer", "suppliers/$two->supplier1", "own-store/$two->store", "products/$two->rice/history"] as $url) {
            $this->actingAs($one->owner)->get("/partner/$url")->assertNotFound();
        }
        $this->getJson("/partner/customers/lookup?phone=$two->customerPhone")->assertJson(['customer' => null]);

        $this->save($one->owner, "/partner/orders/$order/cancel")->assertNotFound();
        $this->save($one->owner, "/partner/people/{$two->staff->id}/new-password")->assertNotFound();
        $this->save($one->owner, "/partner/products/$two->rice", ['name' => 'x', 'unit' => 'x', 'category_id' => $one->category, 'selling_price' => 5])->assertNotFound();
        $this->save($one->owner, '/partner/prices', ['changes' => [['product' => $two->rice, 'old' => 7000, 'new' => '1']]])->assertNotFound();
        // Another partner's area, product and slot inside my own order
        $this->phoneOrder($one, [$two->rice => 1], 9000)->assertUnprocessable();
        $this->phoneOrder($one, [$one->rice => 1], 9000, ['slot' => now()->toDateString().'_'.$two->afternoon])->assertUnprocessable();
        $this->phoneOrder($one, [$one->rice => 1], 9000, ['phone' => '01099999999', 'new_customer' => 1, 'name' => 'x', 'area_id' => $two->area, 'address' => 'x', 'landmark' => 'x'])
            ->assertJsonValidationErrorFor('area_id');

        $this->assertSame('new', $this->owner()->table('orders')->where('id', $order)->value('status'));
        $this->assertSame(7000, $this->owner()->table('products')->where('id', $two->rice)->value('selling_price'));
    }

    public function test_the_database_itself_refuses_writes_into_another_partner(): void
    {
        [$one, $two] = [$this->shop('1'), $this->shop('2')];
        $this->asDb($one->owner);
        $this->assertSame(0, DB::table('products')->where('id', $two->rice)->update(['selling_price' => 1]));
        $this->assertRefused(fn () => DB::table('categories')->insert(['partner_id' => $two->partner, 'name' => 'x']));
        // Linking my row to their record is stopped even for the table owner.
        $this->assertRefused(fn () => $this->owner()->table('supplier_products')->insert(['partner_id' => $one->partner, 'product_id' => $two->rice, 'point_id' => $one->supplier1, 'cost_price' => 1]));
    }

    public function test_a_partner_cannot_make_admins_or_change_what_the_admin_sets(): void
    {
        $one = $this->shop();
        $this->asDb($one->owner);
        foreach (['partner', 'admin'] as $role) {
            $this->assertRefused(fn () => DB::table('users')->insert(['partner_id' => $role === 'admin' ? null : $one->partner, 'role' => $role, 'name' => 'x', 'phone' => '01088888888', 'password' => 'x']));
        }
        $this->assertRefused(fn () => DB::table('users')->where('id', $one->staff->id)->update(['role' => 'partner']));
        $this->assertRefused(fn () => DB::table('partners')->update(['slug' => 'new-slug']));
        $this->assertRefused(fn () => DB::table('areas')->update(['name' => 'x']));
        $this->assertRefused(fn () => DB::table('areas')->update(['boundary' => '[]']));
        $this->assertSame(1, DB::table('areas')->where('id', $one->area)->update(['delivery_cost' => 0]));
    }

    public function test_staff_cannot_reach_cost_prices_money_people_or_settings(): void
    {
        $one = $this->shop();
        foreach (['products', 'prices', 'suppliers', 'own-store', 'team', 'settings', 'trips', 'trips/1', 'dues', 'payables', "products/$one->rice/history"] as $url) {
            $this->actingAs($one->staff)->get("/partner/$url")->assertForbidden();
        }
        $this->save($one->staff, '/partner/prices', ['changes' => [['product' => $one->rice, 'old' => 7000, 'new' => '1']]])->assertForbidden();
        $this->save($one->staff, "/partner/people/{$one->man->id}/new-password")->assertForbidden();

        // The same limits in the database, whatever a page does.
        $this->asDb($one->staff);
        foreach (['supplier_products', 'price_history', 'lots', 'collection_points', 'supplier_ledger', 'delivery_man_ledger', 'extra_cash_ledger', 'settlements', 'collections', 'coupons'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
        $this->assertRefused(fn () => DB::table('customer_ledger')->insert(['partner_id' => $one->partner, 'customer_id' => $one->customer, 'order_id' => 1, 'amount' => -100, 'type' => 'received_by_partner', 'entry_date' => now()]));
        $this->assertSame(0, DB::table('products')->update(['selling_price' => 1]));
        $this->actingAs($one->staff)->get('/trip')->assertForbidden();
    }

    public function test_staff_pages_never_contain_a_cost_price(): void
    {
        $one = $this->shop();
        $this->owner()->table('supplier_products')->update(['cost_price' => 4321]);
        $order = $this->webOrder($one, [$one->rice => 2]);
        foreach (['orders', 'orders/new', "orders/$order", 'customers', "customers/$one->customer", 'dispatch'] as $url) {
            $this->actingAs($one->staff)->get("/partner/$url")->assertOk()->assertDontSee('4321')->assertDontSee('43.21');
        }
    }

    public function test_delivery_man_and_supplier_cannot_open_the_partner_panel(): void
    {
        $one = $this->shop();
        foreach ([$one->man, $one->supplierUser] as $user) {
            $this->actingAs($user)->get('/partner/orders')->assertForbidden();
            $home = $this->actingAs($user)->get('/');
            $home->assertRedirect($user === $one->man ? '/trip' : '/supplier');
            $this->asDb($user);
            $this->assertSame(0, DB::table('customers')->count());
        }
    }

    public function test_a_supplier_reads_only_their_own_account_and_writes_nothing(): void
    {
        [$one, $two] = [$this->shop('1'), $this->shop('2')];
        $this->phoneOrder($one, [$one->rice => 1], 9000)->assertOk();
        $this->fillEmptyTables($one);
        $this->fillEmptyTables($two);
        $this->owner()->table('supplier_ledger')->insert(['partner_id' => $one->partner, 'point_id' => $one->supplier2, 'amount' => 5, 'type' => 'collected', 'entry_date' => now()]);

        $this->asDb($one->supplierUser);
        $open = ['partners' => 1, 'users' => 1, 'supplier_ledger' => 1, 'supplier_products' => 2];
        foreach ($this->tables() as $table) {
            $this->assertSame($open[$table] ?? 0, DB::table($table)->count(), $table);
        }
        $this->assertSame([$one->supplier1], DB::table('supplier_products')->distinct()->pluck('point_id')->all());
        $this->assertSame(['id', 'name', 'unit', 'photo', 'active'], array_keys((array) DB::select('SELECT * FROM app.supplier_goods()')[0])); // no selling price
        $this->assertSame(0, DB::table('supplier_products')->update(['cost_price' => 1]));
        $this->assertRefused(fn () => DB::table('supplier_ledger')->insert(['partner_id' => $one->partner, 'point_id' => $one->supplier1, 'amount' => 5, 'type' => 'collected', 'entry_date' => now()]));

        foreach ([$one->owner, $one->staff, $one->man] as $user) {
            $this->actingAs($user)->get('/supplier')->assertForbidden();
            $this->asDb($user);
            $this->assertSame([], DB::select('SELECT * FROM app.supplier_goods()'));
        }
    }

    public function test_the_admin_reaches_only_partners_their_logins_and_areas(): void
    {
        $one = $this->shop();
        $admin = $this->admin();
        $this->phoneOrder($one, [$one->rice => 1], 9000)->assertOk();
        $this->fillEmptyTables($one);

        $this->asDb($admin);
        $open = ['partners' => 1, 'users' => 2, 'areas' => 2]; // the admin and the partner, not the partner's people
        foreach ($this->tables() as $table) {
            $this->assertSame($open[$table] ?? 0, DB::table($table)->count(), $table);
        }
        foreach (['staff', 'admin'] as $role) {
            $this->assertRefused(fn () => DB::table('users')->insert(['partner_id' => $role === 'admin' ? null : $one->partner, 'role' => $role, 'name' => 'x', 'phone' => '01088888888', 'password' => 'x']));
        }
        $this->assertRefused(fn () => DB::table('partners')->update(['slug' => 'new-slug'])); // printed QR codes keep working
        $this->actingAs($admin)->get('/partner/orders')->assertForbidden();
        $this->actingAs($admin)->get('/')->assertRedirect('/admin/partners');

        foreach ([$one->owner, $one->staff, $one->man, $one->supplierUser] as $user) {
            foreach (['partners', 'partners/new', 'areas'] as $page) {
                $this->actingAs($user)->get("/admin/$page")->assertForbidden();
            }
            $this->save($user, '/admin/partners', ['name' => 'x'])->assertForbidden();
            $this->save($user, "/admin/areas/$one->area", ['name' => 'x'])->assertForbidden();
            $this->save($user, "/admin/people/{$one->owner->id}/new-password")->assertForbidden();
        }
        $this->asDb($one->owner);
        $this->assertRefused(fn () => DB::table('areas')->insert(['partner_id' => $one->partner, 'name' => 'x', 'boundary' => '[]']));
        $this->assertRefused(fn () => DB::table('partners')->insert(['name' => 'x', 'owner_name' => 'x', 'phone' => '01088888888', 'slug' => 'xxx']));
    }

    public function test_ledgers_and_confirmed_settlements_cannot_be_rewritten(): void
    {
        $one = $this->shop();
        $this->fillEmptyTables($one);
        foreach (['customer_ledger', 'supplier_ledger', 'delivery_man_ledger', 'extra_cash_ledger', 'price_history', 'trip_cash_entries'] as $table) {
            $this->assertRefused(fn () => $this->owner()->table($table)->update(['created_at' => now()]));
            $this->assertRefused(fn () => $this->owner()->table($table)->delete());
        }
        $this->assertRefused(fn () => $this->owner()->table('settlements')->update(['cash_in_hand' => 5]));
    }

    private function assertRefused(callable $action): void
    {
        try {
            $action();
        } catch (QueryException) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail('The database allowed it.');
    }

    private function tables(): array
    {
        return $this->owner()->table('pg_tables')->where('schemaname', 'public')->whereNotIn('tablename', self::OPEN)->pluck('tablename')->all();
    }

    /** One row in each table that phase 1 screens do not fill yet. */
    private function fillEmptyTables(object $s): void
    {
        $p = ['partner_id' => $s->partner];
        $db = $this->owner();
        $user = $s->owner->id;
        $man = $s->man->id;
        $order = $db->table('orders')->where($p)->value('id') ?? $this->webOrder($s, [$s->rice => 1]);
        $trip = $db->table('trips')->insertGetId($p + ['area_id' => $s->area, 'delivery_date' => now(), 'slot_name' => 'x', 'slot_starts_at' => '10:00', 'slot_ends_at' => '12:00', 'delivery_man_id' => $man, 'created_by' => $user]);
        $lot = $db->table('lots')->insertGetId($p + ['point_id' => $s->store, 'product_id' => $s->rice, 'quantity' => 1, 'remaining' => 1, 'total_cost' => 1, 'remaining_cost' => 1, 'bought_on' => now()]);
        $t = $p + ['trip_id' => $trip];
        $u = $t + ['user_id' => $user];
        foreach ([
            'coupons' => $p + ['code' => 'x', 'type' => 'fixed', 'value' => 1, 'expires_on' => now()],
            'order_events' => $p + ['order_id' => $order, 'event' => 'new'],
            'lot_movements' => $p + ['lot_id' => $lot, 'quantity' => 1, 'cost' => 1, 'reason' => 'bought'],
            'trip_cash_entries' => $u + ['kind' => 'opening', 'amount' => 1, 'user_role' => 'partner'],
            'collections' => $u + ['point_id' => $s->supplier1, 'product_id' => $s->rice, 'quantity' => 1, 'cost' => 1],
            'outside_purchases' => $u + ['product_id' => $s->rice, 'quantity' => 1, 'total_paid' => 1],
            'returns' => $u + ['product_id' => $s->rice, 'point_id' => $s->supplier1, 'quantity' => 1, 'cost' => 1],
            'trip_expenses' => $u + ['amount' => 1, 'note' => 'x'],
            'order_payments' => $u + ['order_id' => $order, 'amount' => 1, 'for_order' => 1, 'for_old_due' => 0],
            'settlements' => $t + ['status' => 'confirmed'] + array_fill_keys(['opening_cash', 'ordered_value', 'lost_discount', 'delivered_value', 'returned_value', 'new_due', 'old_due', 'collection', 'expenses', 'payable', 'cash_in_hand', 'difference', 'goods_cost'], 0),
            'settlement_events' => $u + ['event' => 'submitted'],
            'customer_ledger' => $p + ['customer_id' => $s->customer, 'order_id' => $order, 'amount' => 1, 'type' => 'order_due', 'entry_date' => now()],
            'supplier_ledger' => $p + ['point_id' => $s->supplier1, 'amount' => 1, 'type' => 'collected', 'entry_date' => now()],
            'delivery_man_ledger' => $p + ['delivery_man_id' => $man, 'amount' => 1, 'type' => 'short', 'entry_date' => now()],
            'extra_cash_ledger' => $t + ['delivery_man_id' => $man, 'amount' => 1, 'type' => 'over', 'entry_date' => now()],
        ] as $table => $row) {
            $db->table($table)->insert($row);
        }
    }
}
