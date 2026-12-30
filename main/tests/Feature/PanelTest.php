<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Packets;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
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
        $this->owner()->table('products')->where('id', $one->rice)->update(['assigned' => false]);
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

    public function test_the_admin_adds_a_partner_who_can_log_in(): void
    {
        $admin = $this->admin();
        $key = (string) Str::uuid();
        $new = ['name' => 'সবুজ ডেলিভারি', 'owner_name' => 'মাহবুব আলম', 'phone' => '০১০৮৮৮৮৮৮৮৮', 'lat' => '24.37', 'lng' => '88.6'];
        $reply = $this->save($admin, '/admin/partners', $new, $key)->assertOk()->assertJsonPath('login.url', 'http://localhost:8000/partner/login')->assertJsonMissingPath('login.shop')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertMatchesRegularExpression('/^\d{4}-\d{4}$/', $reply->json('login.password'));
        $this->save($admin, '/admin/partners', $new, $key)->assertUnprocessable(); // the same tap again adds nobody and shows no wrong password
        $this->assertSame(1, $this->owner()->table('partners')->count());

        $this->actingAs($admin)->get('/admin/partners')->assertOk()->assertSee(t('admin.no_area'))->assertSee(t('assign.give'));
        $this->actingAs($admin)->post('/logout')->assertRedirect('/admin/login');
        $this->post('/partner/login', ['phone' => '01088888888', 'password' => $reply->json('login.password')])->assertRedirect('/partner/orders');
        foreach (['orders', 'orders/new', 'customers', 'dispatch', 'trips', 'products', 'prices', 'suppliers', 'own-store', 'dues', 'payables', 'team', 'settings'] as $page) {
            $this->get("/partner/$page")->assertOk(); // every page works while the business is still empty
        }
        $this->save($admin, '/admin/partners', ['name' => 'other'] + $new)->assertJsonPath('errors.phone.0', t('errors.phone_taken'));
        $this->assertSame(0, $this->owner()->table('partners')->where('name', 'other')->count()); // nothing half made
    }

    public function test_each_panel_has_its_own_address_and_login(): void
    {
        $one = $this->shop();
        $home = ['admin' => [$this->admin(), '/admin/partners'], 'partner' => [$one->owner, '/partner/orders'], 'delivery' => [$one->man, '/trip'], 'supplier' => [$one->supplierUser, '/supplier']];
        foreach ($home as $panel => [$user, $page]) {
            $this->startSession();
            $this->app['session']->flush();
            $this->get("/$panel")->assertRedirect("/$panel/login");
            $this->get($page)->assertRedirect("/$panel/login");
            $this->get("/$panel/login")->assertOk()->assertSee(t("login.panels.$panel"));
            $this->post("/$panel/login", ['phone' => $user->phone, 'password' => self::PASSWORD])->assertRedirect($page);
            $this->get("/$panel/login")->assertRedirect($page);
            if ($panel !== 'supplier') {
                $this->get("/$panel")->assertRedirect($page);
            }
            $this->get('/')->assertOk()->assertSee(t('shop.other_area')); // the main address is the shop for everyone
            $this->post('/logout')->assertRedirect("/$panel/login");
        }
        $this->get('/login')->assertRedirect('/partner/login'); // old bookmarks
        $this->actingAs($one->staff)->get('/partner')->assertRedirect('/partner/orders');
        $this->save($one->owner, '/partner/team', ['name' => 'নতুন', 'phone' => '01055555555', 'role' => 'staff'])->assertOk(); // only delivery men can be added
        $this->assertSame('delivery_man', $this->owner()->table('users')->where('phone', '01055555555')->value('role'));
    }

    public function test_the_admin_adds_products(): void
    {
        Storage::fake('public');
        [$one, $admin] = [$this->shop(), $this->admin()];
        $data = ['name' => 'মুড়ি', 'unit' => '500 গ্রাম', 'new_category' => 'নাস্তা'];
        $this->save($admin, '/admin/products', $data + ['photo' => UploadedFile::fake()->image('a.jpg', 900, 600)])->assertOk();
        $item = $this->owner()->table('catalogue')->orderByDesc('id')->first();
        $this->assertSame([480, 480, IMAGETYPE_WEBP], array_slice(getimagesizefromstring(Storage::disk('public')->get($item->photo)), 0, 3));
        $this->save($admin, '/admin/products', ['name' => 'x'] + $data + ['photo' => UploadedFile::fake()->createWithContent('a.jpg', '<?php echo 1;')])->assertUnprocessable();
        $this->save($admin, '/admin/products', $data)->assertJsonPath('errors.name.0', t('errors.product_exists'));
        $this->get('/')->assertSee('মুড়ি')->assertSee('নাস্তা');
        $this->save($one->owner, '/admin/products', ['name' => 'y'] + $data)->assertForbidden();

        // A new name reaches the partners. Switched off: nobody can order it anywhere.
        $this->save($admin, "/admin/products/$one->riceItem", ['name' => 'মিনিকেট চাল', 'unit' => '1 কেজি', 'category_id' => $one->category, 'active' => 1])->assertOk();
        $this->assertSame(['মিনিকেট চাল', true], [$this->owner()->table('products')->find($one->rice)->name, $this->owner()->table('products')->find($one->rice)->active]);
        $this->save($admin, "/admin/products/$one->riceItem", ['name' => 'মিনিকেট চাল', 'unit' => '1 কেজি', 'category_id' => $one->category])->assertOk();
        $this->assertFalse($this->owner()->table('products')->find($one->rice)->active);
        $this->get('/')->assertDontSee('মিনিকেট চাল');
        $this->actingAs($admin)->get('/admin/products')->assertOk()->assertSee('মিনিকেট চাল')->assertSee('Partner 1')->assertDontSee('৳');
    }

    public function test_the_admin_decides_which_partner_sells_what(): void
    {
        [$one, $two, $admin] = [$this->shop('1'), $this->shop('2'), $this->admin()];
        $egg = $this->owner()->table('catalogue')->insertGetId(['category_id' => $one->category, 'name' => 'ডিম', 'unit' => '12টি']);
        $has = fn ($s) => $this->owner()->table('products')->where(['partner_id' => $s->partner, 'assigned' => true])->orderBy('catalogue_id')->pluck('catalogue_id')->all();
        $this->actingAs($admin)->get('/admin/assign')->assertOk();
        $page = $this->actingAs($admin)->get("/admin/assign/$one->partner")->assertOk()->getContent();
        $this->assertSame(2, preg_match_all('/name="products\[\]"[^>]*checked/', $page));
        $key = (string) Str::uuid();
        $this->save($admin, "/admin/assign/$one->partner", ['products' => [$one->riceItem, $egg, 999999]], $key)->assertOk();
        $this->save($admin, "/admin/assign/$one->partner", ['products' => [$one->riceItem, $egg, 999999]], $key)->assertOk(); // a double tap
        $this->assertSame([[$one->riceItem, $egg], [$one->riceItem, $one->oilItem]], [$has($one), $has($two)]); // the other partner keeps theirs
        $this->actingAs($one->owner)->get('/partner/products')->assertSee('ডিম')->assertDontSee('তেল');
        $this->actingAs($two->owner)->get('/partner/products')->assertDontSee('ডিম')->assertSee('তেল');

        // Taken away and given back: the old price and costs are still there.
        $this->save($admin, "/admin/assign/$one->partner", ['products' => [$one->oilItem]])->assertOk();
        $oil = $this->owner()->table('products')->find($one->oil);
        $this->assertSame([19000, true, 1], [$oil->selling_price, $oil->active, $this->owner()->table('supplier_products')->where('product_id', $one->oil)->count()]);
        $this->save($admin, "/admin/assign/$one->partner")->assertOk(); // none at all
        $this->assertSame([], $has($one));
        $this->save($one->owner, "/admin/assign/$one->partner", ['products' => [$one->oilItem]])->assertForbidden();
        $this->save($admin, '/admin/assign/999999', ['products' => []])->assertNotFound();
    }

    public function test_the_admin_gives_a_new_password_and_switches_a_partner_off(): void
    {
        [$one, $two] = [$this->shop('1'), $this->shop('2')];
        $admin = $this->admin();
        $password = $this->save($admin, "/admin/people/{$one->owner->id}/new-password")->assertOk()->json('login.password');
        $this->assertTrue(Hash::check(str_replace('-', '', $password), $this->owner()->table('users')->find($one->owner->id)->password));
        $this->save($admin, "/admin/people/{$one->staff->id}/new-password")->assertNotFound(); // that is the partner's job
        $this->save($admin, "/admin/people/$admin->id/new-password")->assertNotFound();

        $this->save($admin, "/admin/partners/$one->partner", ['name' => 'নতুন নাম', 'owner_name' => 'নতুন মালিক', 'phone' => '01000000000'])->assertOk(); // not ticked: off
        $row = $this->owner()->table('partners')->find($one->partner);
        $this->assertSame(['নতুন নাম', 'নতুন মালিক', false, '01000000001'], [$row->name, $row->owner_name, $row->active, $row->phone]);
        $this->assertSame('নতুন মালিক', $this->owner()->table('users')->find($one->owner->id)->name);
        $this->assertStringNotContainsString('value="'.$one->area.'"', $this->get('/checkout')->getContent()); // no orders for these areas
        foreach ([$one->owner, $one->staff, $one->man, $one->supplierUser] as $user) {
            $this->actingAs($user)->get(['partner' => '/partner/orders', 'staff' => '/partner/orders', 'delivery_man' => '/trip', 'supplier' => '/supplier'][$user->role])->assertRedirect('/'.$user->panel().'/login');
        }
        $this->actingAs($two->owner)->get('/partner/orders')->assertOk();
        $this->save($admin, "/admin/partners/$one->partner", ['name' => 'নতুন নাম', 'owner_name' => 'নতুন মালিক', 'active' => 1])->assertOk();
        $this->assertStringContainsString('value="'.$one->area.'"', $this->get('/checkout')->getContent());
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
        $this->actingAs($admin)->get('/checkout')->assertDontSee('স্টেশন পাড়া');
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
        $elsewhere = json_encode([[24.5, 88.59], [24.51, 88.6], [24.5, 88.61]]);
        // One with customers stays, but its shape can change and the delivery cost is kept.
        $this->save($admin, "/admin/areas/$one->area", $new(['partner_id' => $two->partner, 'boundary' => $elsewhere]))->assertJsonPath('errors.partner_id.0', t('errors.area_in_use'));
        $this->save($admin, "/admin/areas/$one->area", $new(['boundary' => $elsewhere]))->assertOk();
        $this->assertSame(2000, $this->owner()->table('areas')->find($one->area)->delivery_cost);
    }

    public function test_areas_never_share_ground_or_cross_themselves(): void
    {
        $one = $this->shop();
        $admin = $this->admin();
        $square = fn ($lat, $lng) => [[$lat, $lng], [$lat, $lng + 0.01], [$lat + 0.01, $lng + 0.01], [$lat + 0.01, $lng]];
        $send = fn (array $boundary, string $name = 'x', string $id = '', array $more = []) => $this->save($admin, "/admin/areas$id", $more + ['name' => $name, 'partner_id' => $one->partner, 'boundary' => json_encode($boundary)]);

        $send($square(24.37, 88.59), 'মাঝের')->assertOk()->assertJsonPath('message', t('areas.saved_no_cost', ['name' => 'মাঝের', 'partner' => $this->owner()->table('partners')->find($one->partner)->name]));
        $id = $this->owner()->table('areas')->where('name', 'মাঝের')->value('id');
        $over = t('js.overlaps', ['names' => 'মাঝের']);
        $send($square(24.375, 88.595))->assertJsonPath('errors.boundary.0', $over); // a corner over it
        $send($square(24.37, 88.59))->assertJsonPath('errors.boundary.0', $over); // the same place
        $send([[24.372, 88.592], [24.372, 88.594], [24.374, 88.594]])->assertJsonPath('errors.boundary.0', $over); // inside it
        $send([[24.374, 88.58], [24.374, 88.61], [24.376, 88.61], [24.376, 88.58]])->assertJsonPath('errors.boundary.0', $over); // across it, no corner inside
        $send([[24.5, 88.5], [24.51, 88.53], [24.52, 88.51], [24.495, 88.52]])->assertJsonPath('errors.boundary.0', t('js.crosses'));

        // Side by side is fine, also with a corner on the neighbour's line, and a double tap leaves one corner.
        $send($square(24.37, 88.6), 'পাশের')->assertOk();
        $send([[24.38, 88.59], [24.38, 88.59], [24.38, 88.593333], [24.39, 88.593333]], 'ওপরের')->assertOk();
        $this->assertCount(3, json_decode($this->owner()->table('areas')->where('name', 'ওপরের')->value('boundary')));

        // An area can move inside its own old place. One that was already over another can still get a new name.
        $send($square(24.3701, 88.59), 'মাঝের', "/$id")->assertJsonPath('errors.boundary.0', t('js.overlaps', ['names' => 'ওপরের']));
        $send([[24.371, 88.591], [24.371, 88.599], [24.379, 88.599]], 'মাঝের', "/$id")->assertOk();
        $this->owner()->table('areas')->where('name', 'পাশের')->update(['boundary' => json_encode($square(24.37, 88.59))]);
        $send([[24.371, 88.591], [24.371, 88.599], [24.379, 88.599]], 'নতুন নাম', "/$id")->assertOk();
    }

    public function test_the_admin_closes_and_deletes_areas(): void
    {
        $one = $this->shop();
        $admin = $this->admin();
        $data = ['name' => 'Area A', 'partner_id' => $one->partner, 'boundary' => json_encode([[24.3, 88.5], [24.31, 88.5], [24.3, 88.51]])];
        $value = 'value="'.$one->area.'"';
        $this->save($admin, "/admin/areas/$one->area", $data)->assertOk();
        $this->assertStringContainsString($value, $this->get('/checkout')->getContent());
        $this->save($admin, "/admin/areas/$one->area", $data + ['active' => 0])->assertOk();
        $this->assertStringNotContainsString($value, $this->get('/checkout')->getContent());
        $this->actingAs($one->owner)->get('/partner/settings')->assertSee(t('areas.closed_by_admin'));
        $this->actingAs($one->owner)->get('/partner/orders/new')->assertOk()->assertSee('Area A'); // phone orders go on
        $this->save($admin, "/admin/areas/$one->area", $data + ['active' => 1])->assertOk();
        $this->assertStringContainsString($value, $this->get('/checkout')->getContent());

        $this->save($admin, "/admin/areas/$one->area/delete")->assertJsonPath('message', t('errors.area_has_history')); // it has customers
        $this->save($one->owner, "/admin/areas/$one->areaNoCost/delete")->assertForbidden();
        $key = (string) Str::uuid();
        $this->save($admin, "/admin/areas/$one->areaNoCost/delete", [], $key)->assertOk();
        $this->save($admin, "/admin/areas/$one->areaNoCost/delete", [], $key)->assertOk(); // a double tap
        $this->assertSame([$one->area], $this->owner()->table('areas')->pluck('id')->all());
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
        $shop = $this->get('/delivery/app.webmanifest')->assertOk()->assertJson(['start_url' => '/delivery', 'id' => '/delivery']);
        foreach ($shop->json('icons') as $icon) {
            $size = getimagesize(public_path($icon['src']));
            $this->assertSame($icon['sizes'], "$size[0]x$size[1]");
        }
        $this->get('/')->assertSee('http://localhost:8000/app.webmanifest');
        $this->get('/partner/login')->assertSee('/partner/app.webmanifest')->assertSee('/sw.js?v=');
        $this->assertSame([], $this->get('/offline')->assertOk()->assertSee(t('offline.title'))->headers->getCookies()); // kept on phones, so nothing personal
    }

    public function test_a_saved_change_throws_away_pages_fetched_ahead(): void
    {
        $one = $this->shop();
        $this->actingAs($one->owner)->get('/partner/products')->assertHeaderMissing('Clear-Site-Data')->assertSee('speculationrules');
        $this->save($one->owner, "/partner/products/$one->rice", ['selling_price' => '71'])->assertOk()->assertHeader('Clear-Site-Data', '"prefetchCache"');
    }

    public function test_the_admin_sets_the_center_of_an_area_and_its_partner_cannot_move_it(): void
    {
        $one = $this->shop();
        $admin = $this->admin();
        $area = $this->owner()->table('areas')->find($one->area);
        $form = ['name' => $area->name, 'partner_id' => $one->partner, 'boundary' => '[[24.36,88.59],[24.36,88.61],[24.38,88.61],[24.38,88.59]]'];
        $this->owner()->table('areas')->where('id', '<>', $one->area)->delete(); // the sample areas are single points
        $this->save($admin, "/admin/areas/$one->area", $form + ['center' => '[95,88.6]'])->assertJsonValidationErrorFor('center');
        $this->save($admin, "/admin/areas/$one->area", $form + ['center' => '[24.37,88.6]'])->assertOk();
        $this->assertSame(24.37, (float) $this->owner()->table('areas')->where('id', $one->area)->value('center_lat'));
        $this->actingAs($admin)->get('/admin/areas')->assertSee('24.37');

        $this->asDb($one->owner);
        $this->expectException(QueryException::class);
        DB::table('areas')->where('id', $one->area)->update(['center_lat' => 1]);
    }

    public function test_the_admin_pins_a_partners_office_and_the_partner_cannot_move_it(): void
    {
        $one = $this->shop();
        $admin = $this->admin();
        $new = ['name' => 'অফিস সহ', 'owner_name' => 'মালিক', 'phone' => '01077777777'];
        $this->save($admin, '/admin/partners', $new)->assertJsonValidationErrorFor('lat'); // the pin is asked for
        $this->save($admin, '/admin/partners', $new + ['lat' => '24.37', 'lng' => '88.6'])->assertOk();
        $this->assertSame(24.37, (float) $this->owner()->table('partners')->where('name', 'অফিস সহ')->value('office_lat'));

        $names = ['name' => 'নাম', 'owner_name' => 'মালিক', 'active' => 1];
        $this->save($admin, "/admin/partners/$one->partner", $names + ['lat' => '24.38', 'lng' => '88.61'])->assertOk();
        $this->save($admin, "/admin/partners/$one->partner", $names + ['lat' => '', 'lng' => ''])->assertOk(); // no new pin: the old one stays
        $this->assertSame(88.61, (float) $this->owner()->table('partners')->where('id', $one->partner)->value('office_lng'));
        $this->actingAs($admin)->get('/admin/partners')->assertSee('q=24.38,88.61', false);

        $this->asDb($one->owner);
        $this->expectException(QueryException::class);
        DB::table('partners')->where('id', $one->partner)->update(['office_lat' => 1]);
    }

    public function test_the_delivery_man_sees_loose_goods_as_one_packet_per_order(): void
    {
        $one = $this->shop();
        $admin = $this->admin();
        $item = $this->owner()->table('catalogue')->join('products', 'products.catalogue_id', '=', 'catalogue.id')->where('products.id', $one->rice)->first(['catalogue.id', 'catalogue.name', 'catalogue.unit', 'catalogue.category_id']);
        $this->save($admin, "/admin/products/$item->id", ['name' => $item->name, 'unit' => $item->unit, 'category_id' => $item->category_id, 'active' => 1, 'per_order' => 1])->assertOk();
        $this->assertTrue($this->owner()->table('products')->where('id', $one->rice)->value('per_order'));
        $this->assertSame('6 কেজি', Packets::size('2 কেজি', 3));
        $this->assertSame('1500 গ্রাম', Packets::size('500 গ্রাম', 3));
        $this->assertSame('2 × আধা কেজি', Packets::size('আধা কেজি', 2));

        // On the road, the delivery man reads which packet is this order's.
        $this->phoneOrder($one, [$one->rice => 3], 23000)->assertOk();
        $order = $this->owner()->table('orders')->sole();
        $this->save($one->owner, '/partner/dispatch', ['date' => now()->toDateString(), 'slot_id' => $one->afternoon, 'area_ids' => [$one->area],
            'delivery_man_id' => $one->man->id, 'opening_cash' => '0', 'seen_count' => 1, 'seen_total' => $order->total])->assertOk();
        $trip = $this->owner()->table('trips')->value('id');
        $this->owner()->table('trips')->where('id', $trip)->update(['stage' => 'delivering']);
        $this->owner()->table('orders')->where('id', $order->id)->update(['status' => 'out_for_delivery']);
        $this->actingAs($one->man)->get("/trip/$trip/orders/$order->id")->assertOk()->assertSee(t('packets.no', ['n' => 1]));
    }

    public function test_logout_is_on_the_settings_page_of_every_panel(): void
    {
        $one = $this->shop();
        $pages = [[$this->admin(), '/admin/account', '/admin/partners'], [$one->owner, '/partner/settings', '/partner/orders'], [$one->owner, '/partner/team', '/partner/products'],
            [$one->staff, '/partner/account', '/partner/orders'], [$one->man, '/trip/account', '/trip'], [$one->supplierUser, '/supplier/account', '/supplier']];
        foreach ($pages as [$user, $with, $without]) {
            $this->actingAs($user)->get($with)->assertOk()->assertSee('/logout', false);
            $this->actingAs($user)->get($without)->assertOk()->assertDontSee('/logout', false);
        }
    }
}
