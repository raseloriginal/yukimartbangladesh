<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The supplier panel, the admin panel, and what makes the site installable. */
class PanelTest extends TestCase
{
    private function entry(object $s, string $type, int $amount, string $date, array $more = [], ?int $point = null): void
    {
        $this->owner()->table('supplier_ledger')->insert($more + ['partner_id' => $s->partner, 'point_id' => $point ?? $s->supplier1, 'type' => $type, 'amount' => $amount, 'entry_date' => $date]);
    }

    private function text($reply): string
    {
        return preg_replace('/\s+/', ' ', strip_tags(str_replace('<', ' <', preg_replace('/<script.*?<\/script>/s', '', $reply->getContent()))));
    }

    public function test_the_supplier_sees_what_is_owed_what_was_taken_and_nothing_else(): void
    {
        $one = $this->shop();
        [$old, $yesterday, $today] = [now()->subDays(2)->toDateString(), now()->subDay()->toDateString(), now()->toDateString()];
        $rice = fn (int $n) => ['product_id' => $one->rice, 'quantity' => $n];
        $this->entry($one, 'collected', 124000, $old, $rice(20));
        $this->entry($one, 'paid', -124000, $yesterday, ['note' => 'আগের দিনের হিসাব']);
        $this->entry($one, 'collected', 98400, $yesterday, ['product_id' => $one->oil, 'quantity' => 6]);
        $this->entry($one, 'returned', -12400, $yesterday, $rice(2));
        $this->entry($one, 'collected', 74400, $today, $rice(12));
        $this->entry($one, 'handed_back', -12400, $today, $rice(2));
        $this->entry($one, 'collected', 52500, $today, ['product_id' => $one->oil, 'quantity' => 3]);
        $this->entry($one, 'collected', 99900, $today, $rice(9), $one->supplier2);

        $home = $this->text($this->actingAs($one->supplierUser)->get('/supplier')->assertOk());
        foreach (['৳2,005', 'গতকাল পর্যন্ত ৳860', 'আজ ৳1,145', '10টি × ৳62', '৳620', '3টি × ৳175', '৳525', 'আজকের মোট ৳1,145'] as $part) {
            $this->assertStringContainsString($part, $home);
        }
        $history = $this->text($this->actingAs($one->supplierUser)->get('/supplier/history')->assertOk());
        foreach (['দিনশেষে পাওনা ৳2,005', 'দিনশেষে পাওনা ৳860', 'দিনশেষে পাওনা ৳1,240', 'চাল 10টি, তেল 3টি ৳1,145', 'চাল 2টি ৳124', 'আগের দিনের হিসাব ৳1,240'] as $part) {
            $this->assertStringContainsString($part, $history);
        }
        $products = $this->actingAs($one->supplierUser)->get('/supplier/products')->assertOk()->assertSee('৳62')->assertSee('৳175');
        foreach ([$home, $history, $products->getContent()] as $page) {
            foreach (['৳70', '৳190', '৳63', '৳999', 'Customer', 'S2'] as $hidden) { // selling prices, the other supplier
                $this->assertStringNotContainsString($hidden, $page);
            }
        }
    }

    public function test_the_supplier_pages_with_nothing_an_advance_and_a_changed_price(): void
    {
        $one = $this->shop();
        $this->actingAs($one->supplierUser)->get('/supplier')->assertOk()->assertSee('৳0')->assertSee(t('supplier.none_today'));
        $this->actingAs($one->supplierUser)->get('/supplier/history')->assertOk()->assertSee(t('supplier.no_history'));
        $this->entry($one, 'collected', 6200, now()->toDateString(), ['product_id' => $one->rice, 'quantity' => 1]);
        $this->entry($one, 'collected', 12800, now()->toDateString(), ['product_id' => $one->rice, 'quantity' => 2]);
        $this->actingAs($one->supplierUser)->get('/supplier')->assertSee('3টি')->assertDontSee('×'); // two prices today, so no single one is shown
        $this->entry($one, 'returned', -25000, now()->toDateString(), ['product_id' => $one->oil, 'quantity' => 1]);
        $this->actingAs($one->supplierUser)->get('/supplier')->assertSee(t('supplier.advance'))->assertSee('৳60')->assertSee(t('supplier.returned_today'));

        // A product that is switched off is no longer bought, but its history stays.
        $this->owner()->table('products')->where('id', $one->rice)->update(['active' => false]);
        $this->actingAs($one->supplierUser)->get('/supplier/products')->assertDontSee('চাল')->assertSee('তেল');
        $this->actingAs($one->supplierUser)->get('/supplier/history')->assertSee('চাল 3টি');
    }

    public function test_many_days_of_history_keep_the_right_balance_on_every_page(): void
    {
        $one = $this->shop();
        for ($i = 0; $i < 35; $i++) {
            $this->entry($one, 'collected', 6200, now()->subDays($i)->toDateString(), ['product_id' => $one->rice, 'quantity' => 1]);
        }
        $this->assertStringContainsString('দিনশেষে পাওনা ৳2,170', $this->text($this->actingAs($one->supplierUser)->get('/supplier/history')));
        $second = $this->text($this->actingAs($one->supplierUser)->get('/supplier/history?page=2'));
        $this->assertStringContainsString('দিনশেষে পাওনা ৳310', $second);
        $this->assertStringContainsString('দিনশেষে পাওনা ৳62', $second);
    }

    public function test_the_admin_adds_a_partner_who_can_log_in_and_open_a_shop(): void
    {
        $admin = $this->admin();
        $key = (string) Str::uuid();
        $new = ['name' => 'সবুজ ডেলিভারি', 'owner_name' => 'মাহবুব আলম', 'slug' => ' Sobuj ', 'phone' => '০১০৮৮৮৮৮৮৮৮'];
        $reply = $this->save($admin, '/admin/partners', $new, $key)->assertOk()->assertJsonPath('login.shop', 'http://localhost:8000/sobuj')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertMatchesRegularExpression('/^\d{4}-\d{4}$/', $reply->json('login.password'));
        $this->save($admin, '/admin/partners', $new, $key)->assertUnprocessable(); // the same tap again adds nobody and shows no wrong password
        $this->assertSame(1, $this->owner()->table('partners')->count());

        $this->actingAs($admin)->get('/admin/partners')->assertOk()->assertSee(t('admin.no_area'))->assertSee('sobuj');
        $this->get('/sobuj')->assertOk()->assertSee('সবুজ ডেলিভারি');
        $this->actingAs($admin)->post('/logout');
        $this->post('/login', ['phone' => '01088888888', 'password' => $reply->json('login.password')])->assertRedirect('/');
        foreach (['orders', 'orders/new', 'customers', 'dispatch', 'trips', 'products', 'prices', 'suppliers', 'own-store', 'dues', 'payables', 'team', 'settings'] as $page) {
            $this->get("/partner/$page")->assertOk(); // every page works while the business is still empty
        }

        foreach (['sobuj' => 'taken', 'login' => 'taken', 'offline' => 'taken', 'সবুজ' => 'regex', 'a b' => 'regex', 'ab' => 'regex', '-ab' => 'regex', "abc\n" => null] as $slug => $why) {
            $try = $this->save($admin, '/admin/partners', ['slug' => $slug, 'phone' => '01088888889'] + $new);
            $why ? $try->assertUnprocessable()->assertJsonPath('errors.slug.0', $why === 'taken' ? t('errors.slug_taken') : t('validation')['slug.regex']) : $try->assertOk();
        }
        $this->save($admin, '/admin/partners', ['slug' => 'other'] + $new)->assertJsonPath('errors.phone.0', t('errors.phone_taken'));
        $this->assertSame(0, $this->owner()->table('partners')->where('slug', 'other')->count()); // nothing half made
    }

    public function test_the_admin_gives_a_new_password_and_switches_a_partner_off(): void
    {
        [$one, $two] = [$this->shop('1'), $this->shop('2')];
        $admin = $this->admin();
        $password = $this->save($admin, "/admin/people/{$one->owner->id}/new-password")->assertOk()->json('login.password');
        $this->assertTrue(Hash::check(str_replace('-', '', $password), $this->owner()->table('users')->find($one->owner->id)->password));
        $this->save($admin, "/admin/people/{$one->staff->id}/new-password")->assertNotFound(); // that is the partner's job
        $this->save($admin, "/admin/people/$admin->id/new-password")->assertNotFound();

        $this->save($admin, "/admin/partners/$one->partner", ['name' => 'নতুন নাম', 'owner_name' => 'নতুন মালিক', 'slug' => 'hacked', 'phone' => '01000000000'])->assertOk(); // not ticked: off
        $row = $this->owner()->table('partners')->find($one->partner);
        $this->assertSame(['নতুন নাম', 'নতুন মালিক', false, 'partner-1', '01000000001'], [$row->name, $row->owner_name, $row->active, $row->slug, $row->phone]);
        $this->assertSame('নতুন মালিক', $this->owner()->table('users')->find($one->owner->id)->name);
        $this->get('/partner-1')->assertNotFound();
        foreach ([$one->owner, $one->staff, $one->man, $one->supplierUser] as $user) {
            $this->actingAs($user)->get('/')->assertRedirect();
            $this->actingAs($user)->get(['partner' => '/partner/orders', 'staff' => '/partner/orders', 'delivery_man' => '/trip', 'supplier' => '/supplier'][$user->role])->assertRedirect('/login');
        }
        $this->actingAs($two->owner)->get('/partner/orders')->assertOk();
        $this->save($admin, "/admin/partners/$one->partner", ['name' => 'নতুন নাম', 'owner_name' => 'নতুন মালিক', 'active' => 1])->assertOk();
        $this->get('/partner-1')->assertOk();
    }

    public function test_the_admin_draws_areas_and_gives_them_to_partners(): void
    {
        [$one, $two] = [$this->shop('1'), $this->shop('2')];
        $admin = $this->admin();
        $shape = [[24.3712345678, 88.59], [24.38, 88.6], [24.37, 88.61]];
        $new = fn (array $more = []) => $more + ['name' => 'স্টেশন পাড়া', 'partner_id' => $one->partner, 'boundary' => json_encode($shape)];
        $key = (string) Str::uuid();
        $this->save($admin, '/admin/areas', $new(), $key)->assertOk();
        $this->save($admin, '/admin/areas', $new(), $key)->assertOk(); // a double tap
        $area = $this->owner()->table('areas')->where('name', 'স্টেশন পাড়া')->sole();
        $this->assertSame([[24.371235, 88.59], [24.38, 88.6], [24.37, 88.61]], json_decode($area->boundary));
        $this->assertNull($area->delivery_cost); // hidden from customers until the partner sets it
        $this->actingAs($admin)->get('/partner-1/checkout')->assertDontSee('স্টেশন পাড়া');
        $this->actingAs($one->owner)->get('/partner/settings')->assertSee('স্টেশন পাড়া');
        $this->actingAs($two->owner)->get('/partner/settings')->assertDontSee('স্টেশন পাড়া');
        $this->actingAs($admin)->get("/admin/areas?partner=$two->partner")->assertOk()->assertSee('স্টেশন পাড়া');

        $bad = ['[]', '[[24,88],[25,88]]', '[[24,88],[25,88],[24,88]]', '[[24,88],[25,88],[95,88]]', '[[24,88],[25,88],["x",88]]', '[[24,88],[25,88],{"0":24,"1":88,"2":3}]', 'x', ''];
        foreach ($bad as $boundary) {
            $this->save($admin, '/admin/areas', $new(['boundary' => $boundary]))->assertJsonValidationErrorFor('boundary');
        }
        $this->save($admin, '/admin/areas', $new(['partner_id' => 999999]))->assertJsonValidationErrorFor('partner_id');

        // An unused area can move to another partner, who then sets their own delivery cost.
        $this->owner()->table('areas')->where('id', $area->id)->update(['delivery_cost' => 3000]);
        $this->save($admin, "/admin/areas/$area->id", $new(['name' => 'স্টেশন', 'partner_id' => $two->partner]))->assertOk();
        $moved = $this->owner()->table('areas')->find($area->id);
        $this->assertSame([$two->partner, 'স্টেশন', null], [$moved->partner_id, $moved->name, $moved->delivery_cost]);
        // One with customers stays, but its shape can change and the delivery cost is kept.
        $this->save($admin, "/admin/areas/$one->area", $new(['partner_id' => $two->partner]))->assertJsonPath('errors.partner_id.0', t('errors.area_in_use'));
        $this->save($admin, "/admin/areas/$one->area", $new())->assertOk();
        $this->assertSame(2000, $this->owner()->table('areas')->find($one->area)->delivery_cost);
    }

    public function test_the_first_admin_is_made_on_the_server(): void
    {
        $one = $this->shop();
        $this->artisan('yukimart:admin', ['phone' => '01000000008'])->assertSuccessful();
        $old = $this->owner()->table('users')->where('phone', '01000000008')->sole();
        $this->assertSame(['admin', true], [$old->role, $old->active]);
        $this->artisan('yukimart:admin', ['phone' => '01000000008'])->expectsOutputToContain('New password')->assertSuccessful();
        $this->assertNotSame($old->password, $this->owner()->table('users')->find($old->id)->password);
        $this->artisan('yukimart:admin', ['phone' => $one->staff->phone])->assertFailed();
        $this->artisan('yukimart:admin', ['phone' => '123'])->assertFailed();
        $this->assertSame('staff', User::on('owner')->find($one->staff->id)->role);
    }

    public function test_the_site_can_be_installed(): void
    {
        $this->shop();
        $this->get('/app.webmanifest')->assertOk()->assertHeader('Content-Type', 'application/manifest+json')->assertJson(['start_url' => '/', 'display' => 'standalone', 'lang' => 'bn']);
        $shop = $this->get('/partner-1/app.webmanifest')->assertOk()->assertJson(['name' => 'Partner 1', 'start_url' => '/partner-1', 'scope' => '/partner-1']);
        foreach ($shop->json('icons') as $icon) {
            $size = getimagesize(public_path($icon['src']));
            $this->assertSame($icon['sizes'], "$size[0]x$size[1]");
        }
        $this->get('/partner-1')->assertSee('/partner-1/app.webmanifest');
        $this->get('/login')->assertSee('http://localhost:8000/app.webmanifest')->assertSee('/sw.js?v=');
        $this->assertSame([], $this->get('/offline')->assertOk()->assertSee(t('offline.title'))->headers->getCookies()); // kept on phones, so nothing personal
    }
}
