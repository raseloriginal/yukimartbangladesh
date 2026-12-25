<?php

namespace Tests;

use App\Models\User;
use App\Support\DbUser;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Runs against real PostgreSQL. The website's own role is used for every request, so
 * Row Level Security is really tested. The owner role only sets up and inspects.
 */
abstract class TestCase extends BaseTestCase
{
    protected const PASSWORD = '48261593';

    private static bool $migrated = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        if (! str_ends_with(DB::connection('owner')->getDatabaseName(), '_test')) {
            $this->fail('Refusing to run: this is not the test database.');
        }
        if (! self::$migrated) {
            $this->artisan('migrate:fresh', ['--database' => 'owner', '--force' => true]);
            self::$migrated = true;
        } else {
            $this->owner()->statement('TRUNCATE partners, users, sessions, cache, categories, catalogue, requests CASCADE');
            $this->owner()->statement('ALTER SEQUENCE app.order_numbers RESTART');
        }
        $this->travelTo(now()->setTime(9, 0)); // both of today's slots are open
    }

    protected function tearDown(): void
    {
        DB::disconnect('owner');
        DB::disconnect('pgsql');
        parent::tearDown();
    }

    protected function owner()
    {
        return DB::connection('owner');
    }

    /** One partner with two areas, two suppliers, rice and oil, two slots, and people. Prices from the spec. */
    protected function shop(string $n = '1'): object
    {
        $add = fn (string $table, array $row) => $this->owner()->table($table)->insertGetId($row);
        $s = (object) [];
        $s->partner = $p = $add('partners', ['name' => "Partner $n", 'owner_name' => 'Owner', 'phone' => "0100000000$n", 'free_delivery_min' => 100000]);
        $s->supplier1 = $add('collection_points', ['partner_id' => $p, 'kind' => 'supplier', 'name' => 'S1', 'phone' => "0102000000$n", 'lat' => 24.38, 'lng' => 88.59]);
        $s->supplier2 = $add('collection_points', ['partner_id' => $p, 'kind' => 'supplier', 'name' => 'S2', 'phone' => "0102100000$n", 'lat' => 24.37, 'lng' => 88.60]);
        $s->store = $add('collection_points', ['partner_id' => $p, 'kind' => 'own_store', 'name' => 'Store', 'lat' => 24.37, 'lng' => 88.60]);
        $user = fn ($role, $prefix, $point = null) => User::on('owner')->findOrFail($add('users', [
            'role' => $role, 'partner_id' => $p, 'point_id' => $point, 'name' => "$role $n", 'phone' => $prefix.$n, 'password' => Hash::make(self::PASSWORD),
        ]))->setConnection('pgsql');
        $s->owner = $user('partner', '0101000000');
        $s->staff = $user('staff', '0101100000');
        $s->man = $user('delivery_man', '0101200000');
        $s->supplierUser = $user('supplier', '0102000000', $s->supplier1);
        $s->area = $add('areas', ['partner_id' => $p, 'name' => 'Area A', 'boundary' => '[[24.3,88.5]]', 'delivery_cost' => 2000]);
        $s->areaNoCost = $add('areas', ['partner_id' => $p, 'name' => 'Area B', 'boundary' => '[[24.3,88.5]]']);
        $s->morning = $add('slots', ['partner_id' => $p, 'name' => 'সকাল', 'starts_at' => '10:00', 'ends_at' => '12:00', 'days' => '{0,1,2,3,4,5,6}']);
        $s->afternoon = $add('slots', ['partner_id' => $p, 'name' => 'বিকেল', 'starts_at' => '16:00', 'ends_at' => '18:00', 'days' => '{0,1,2,3,4,5,6}']);
        // The admin's list is the same for every partner.
        $s->category = $this->owner()->table('categories')->value('id') ?? $add('categories', ['name' => 'চাল-ডাল']);
        $item = fn ($name) => $this->owner()->table('catalogue')->where('name', $name)->value('id') ?? $add('catalogue', ['category_id' => $s->category, 'name' => $name, 'unit' => '1 কেজি']);
        $s->riceItem = $item('চাল');
        $s->oilItem = $item('তেল');
        $s->rice = $add('products', ['partner_id' => $p, 'catalogue_id' => $s->riceItem, 'selling_price' => 7000]);
        $s->oil = $add('products', ['partner_id' => $p, 'catalogue_id' => $s->oilItem, 'selling_price' => 19000]);
        foreach ([[$s->rice, $s->supplier1, 6200], [$s->rice, $s->supplier2, 6300], [$s->oil, $s->supplier1, 17500]] as [$item, $point, $cost]) {
            $this->owner()->table('supplier_products')->insert(['partner_id' => $p, 'product_id' => $item, 'point_id' => $point, 'cost_price' => $cost]);
        }
        $s->customer = $add('customers', ['partner_id' => $p, 'name' => "Customer $n", 'phone' => "0103000000$n", 'area_id' => $s->area, 'address' => 'House 1', 'landmark' => 'Mosque', 'lat' => 24.38, 'lng' => 88.59]);
        $s->customerPhone = "0103000000$n";

        return $s;
    }

    protected function admin(): User
    {
        $id = $this->owner()->table('users')->insertGetId(['role' => 'admin', 'name' => 'Admin', 'phone' => '01000000009', 'password' => Hash::make(self::PASSWORD)]);

        return User::on('owner')->findOrFail($id)->setConnection('pgsql');
    }

    /** A website order put straight into the database. ShopSiteTest places real ones. */
    protected function webOrder(object $s, array $items, array $more = []): int
    {
        $lines = [];
        $subtotal = 0;
        foreach ($items as $product => $quantity) {
            $row = $this->owner()->table('products')->find($product);
            $lines[] = ['partner_id' => $s->partner, 'product_id' => $product, 'name' => $row->name, 'unit' => $row->unit, 'price' => $row->selling_price, 'quantity' => $quantity];
            $subtotal += $row->selling_price * $quantity;
        }
        $discount = $more['discount'] ?? 0;
        $delivery = $more['delivery_cost'] ?? 2000;
        $id = $this->owner()->table('orders')->insertGetId($more + [
            'partner_id' => $s->partner, 'number' => random_int(1, 900), 'customer_id' => $s->customer, 'source' => 'web', 'status' => 'new', 'name' => 'Customer', 'phone' => $s->customerPhone,
            'area_id' => $s->area, 'address' => 'House 1', 'landmark' => 'Mosque', 'delivery_date' => now()->toDateString(), 'slot_id' => $s->afternoon, 'slot_name' => 'বিকেল', 'slot_starts_at' => '16:00', 'slot_ends_at' => '18:00',
            'subtotal' => $subtotal, 'discount' => $discount, 'area_cost' => 2000, 'delivery_cost' => $delivery, 'total' => $subtotal - $discount + $delivery,
        ]);
        foreach ($lines as $line) {
            $this->owner()->table('order_items')->insert($line + ['order_id' => $id]);
        }

        return $id;
    }

    /** Log in through the session, so each request loads the user and sets Row Level Security as it does live. */
    public function actingAs($user, $guard = null)
    {
        $this->app['auth']->forgetGuards();
        $this->startSession();
        $this->app['session']->flush();

        return $this->withSession([$this->app['auth']->guard()->getName() => $user->id]);
    }

    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app['auth']->forgetGuards();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    /** Be this person for direct database checks. */
    protected function asDb(?User $user): void
    {
        DbUser::set($user?->id);
    }

    protected function save(User $user, string $url, array $data = [], ?string $key = null)
    {
        return $this->actingAs($user)->postJson($url, $data + ['_key' => $key ?? (string) Str::uuid()]);
    }

    protected function phoneOrder(object $s, array $items, int $total, array $more = [], ?string $key = null, ?User $by = null)
    {
        return $this->save($by ?? $s->owner, '/partner/orders', $more + [
            'phone' => $s->customerPhone, 'slot' => now()->toDateString().'_'.$s->afternoon, 'items' => $items, 'seen_total' => $total,
        ], $key);
    }
}
