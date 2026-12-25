<?php

namespace Database\Seeders;

use App\Services\OrderTotals;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Sample data: 20 products in the admin's list. The first partner sells them all, with 2 areas, 4 suppliers and
 * 2 delivery men. A second partner sells only packed goods, at other prices, in 1 area.
 * Phone numbers start with 010, which is not given to any operator, so nobody real gets a call.
 */
class DatabaseSeeder extends Seeder
{
    private const TK = 100;

    private $db;

    private int $partner;

    public function run(): void
    {
        $password = (string) config('app.seed_password');
        if (! preg_match('/^\d{8}$/', $password)) {
            throw new RuntimeException('Set SEED_PASSWORD (8 digits) in .env first.');
        }
        $this->db = DB::connection('owner');
        $this->db->transaction(fn () => $this->seed(Hash::make($password)));
    }

    private function seed(string $hash): void
    {
        $tk = self::TK;
        $add = fn (string $table, array $row) => $this->db->table($table)->insertGetId($row);

        $this->partner = $p = $add('partners', [
            'name' => 'উপশহর হোম ডেলিভারি', 'owner_name' => 'তানভীর আহমেদ', 'phone' => '01012345678',
            'free_delivery_min' => 1000 * $tk,
        ]);
        $user = fn (string $role, string $name, string $phone, ?int $point = null) => $add('users', [
            'role' => $role, 'partner_id' => $role === 'admin' ? null : $p, 'point_id' => $point,
            'name' => $name, 'phone' => $phone, 'password' => $hash,
        ]);
        $user('admin', 'অ্যাডমিন', '01000000001');
        $owner = $user('partner', 'তানভীর আহমেদ', '01012345678');
        $staff = $user('staff', 'রিনা পারভীন', '01022345678');
        $sumon = $user('delivery_man', 'সুমন', '01032345678');
        $user('delivery_man', 'রফিক', '01042345678');

        // Rajshahi
        $box = fn ($lat, $lng) => json_encode([[$lat - .006, $lng - .008], [$lat - .005, $lng + .008], [$lat + .006, $lng + .007], [$lat + .005, $lng - .007]]);
        $areas = [
            $add('areas', ['partner_id' => $p, 'name' => 'উপশহর', 'delivery_cost' => 20 * $tk, 'boundary' => $box(24.3835, 88.5975)]),
            $add('areas', ['partner_id' => $p, 'name' => 'সাহেব বাজার', 'delivery_cost' => 20 * $tk, 'boundary' => $box(24.3655, 88.6000)]),
        ];
        $slot = fn ($name, $from, $to) => ['id' => $add('slots', [
            'partner_id' => $p, 'name' => $name, 'starts_at' => $from, 'ends_at' => $to, 'days' => '{0,1,2,3,4,5,6}',
        ]), 'name' => $name, 'from' => $from, 'to' => $to];
        $slots = [$slot('সকাল', '10:00', '12:00'), $slot('বিকেল', '16:00', '18:00')];
        $add('coupons', ['partner_id' => $p, 'code' => 'স্বাগতম', 'type' => 'fixed', 'value' => 30 * $tk, 'min_order' => 500 * $tk, 'expires_on' => now()->addMonths(3)]);
        $add('coupons', ['partner_id' => $p, 'code' => 'নতুন বছর', 'type' => 'percent', 'value' => 5, 'min_order' => 800 * $tk, 'expires_on' => now()->addMonth()]);

        $points = [];
        foreach ([['রহমান স্টোর', '01052345671', 24.3801, 88.5949], ['মায়ের দোয়া স্টোর', '01052345672', 24.3769, 88.6012],
            ['জনতা ট্রেডার্স', '01052345673', 24.3722, 88.5987], ['নিউ বিসমিল্লাহ স্টোর', '01052345674', 24.3689, 88.6041]] as [$name, $phone, $lat, $lng]) {
            $points[] = $id = $add('collection_points', ['partner_id' => $p, 'kind' => 'supplier', 'name' => $name, 'phone' => $phone, 'lat' => $lat, 'lng' => $lng]);
            $user('supplier', $name, $phone, $id);
        }
        $store = $add('collection_points', ['partner_id' => $p, 'kind' => 'own_store', 'name' => 'নিজের স্টোর', 'lat' => 24.3822, 'lng' => 88.5981]);

        $cats = [];
        foreach (['চাল-ডাল', 'তেল-লবণ', 'সবজি', 'ডিম-দুধ', 'চা-চিনি', 'সাবান'] as $name) {
            $cats[$name] = $add('categories', ['name' => $name]);
        }
        // name, unit, category, picture, selling, cost at each of the four suppliers
        $list = [
            ['চাল', '1 কেজি', 'চাল-ডাল', 'rice', 70, [62, 63, null, 64]],
            ['সয়াবিন তেল', '1 লিটার', 'তেল-লবণ', 'oil', 190, [175, null, 178, null]],
            ['মসুর ডাল', '1 কেজি', 'চাল-ডাল', 'lentil', 130, [118, 120, null, null]],
            ['ডিম', '12টি', 'ডিম-দুধ', 'egg', 145, [134, 136, null, null]],
            ['আলু', '1 কেজি', 'সবজি', 'potato', 30, [null, 24, 25, null]],
            ['পেঁয়াজ', '1 কেজি', 'সবজি', 'onion', 75, [null, 66, 67, null]],
            ['চিনি', '1 কেজি', 'চা-চিনি', 'sugar', 120, [111, 110, null, 112]],
            ['লবণ', '1 কেজি', 'তেল-লবণ', 'salt', 40, [35, 36, null, null]],
            ['আটা', '1 কেজি', 'চাল-ডাল', 'flour', 55, [48, 49, null, 50]],
            ['চা পাতা', '200 গ্রাম', 'চা-চিনি', 'tea', 110, [96, null, 98, null]],
            ['দুধ', '1 লিটার', 'ডিম-দুধ', 'milk', 90, [80, 82, null, null]],
            ['সাবান', '1টি', 'সাবান', 'soap', 45, [38, 39, null, 38]],
            ['পোলাওর চাল', '1 কেজি', 'চাল-ডাল', null, 140, [126, null, null, 128]],
            ['মুগ ডাল', '1 কেজি', 'চাল-ডাল', null, 150, [null, 136, 138, null]],
            ['সরিষার তেল', '500 মিলি', 'তেল-লবণ', null, 160, [null, null, 144, 145]],
            ['রসুন', '500 গ্রাম', 'সবজি', null, 100, [null, 86, 88, null]],
            ['আদা', '500 গ্রাম', 'সবজি', null, 110, [null, 95, 96, null]],
            ['গুঁড়া দুধ', '500 গ্রাম', 'ডিম-দুধ', null, 420, [388, null, null, 390]],
            ['কাপড় কাচার সাবান', '1টি', 'সাবান', null, 30, [null, null, 24, 25]],
            ['ডিটারজেন্ট', '1 কেজি', 'সাবান', null, 135, [null, null, 118, 120]],
        ];
        $products = $catalogue = [];
        foreach ($list as [$name, $unit, $cat, $picture, $price, $costs]) {
            $item = $add('catalogue', ['category_id' => $cats[$cat], 'name' => $name, 'unit' => $unit, 'photo' => $picture ? "/images/products/$picture.svg" : null]);
            $id = $add('products', ['partner_id' => $p, 'catalogue_id' => $item, 'selling_price' => $price * $tk]);
            $catalogue[$name] = $item;
            $products[$name] = ['product_id' => $id, 'name' => $name, 'unit' => $unit, 'price' => $price * $tk];
            foreach ($costs as $i => $cost) {
                if ($cost) {
                    $this->db->table('supplier_products')->insert(['partner_id' => $p, 'product_id' => $id, 'point_id' => $points[$i], 'cost_price' => $cost * $tk]);
                }
            }
        }

        foreach ([['চাল', 50, 60, 9], ['লবণ', 30, 34, 6], ['চাল', 40, 61, 2]] as [$name, $qty, $cost, $ago]) {
            $lot = $add('lots', ['partner_id' => $p, 'point_id' => $store, 'product_id' => $products[$name]['product_id'], 'quantity' => $qty, 'remaining' => $qty,
                'total_cost' => $qty * $cost * $tk, 'remaining_cost' => $qty * $cost * $tk, 'bought_on' => now()->subDays($ago)->toDateString(), 'created_by' => $owner]);
            $this->db->table('lot_movements')->insert(['partner_id' => $p, 'lot_id' => $lot, 'quantity' => $qty, 'cost' => $qty * $cost * $tk, 'reason' => 'bought', 'user_id' => $owner]);
        }

        $customers = [];
        foreach ([
            ['রহিমা খাতুন', '01062345601', 0, 'বাসা 12, রোড 3', 'মসজিদের পাশে', 24.3841, 88.5969],
            ['করিম উদ্দিন', '01062345602', 0, 'বাসা 5, রোড 7', 'স্কুলের সামনে', 24.3818, 88.5990],
            ['সেলিনা বেগম', '01062345603', 1, 'বাসা 9, রোড 1', 'পানির ট্যাংকের পাশে', null, null],
            ['আবুল কালাম', '01062345604', 1, 'বাসা 21, মাস্টারপাড়া', 'বড় বটগাছের কাছে', 24.3660, 88.6018],
            ['নাসরিন আক্তার', '01062345605', 0, 'বাসা 30, রোড 2', 'খেলার মাঠের পাশে', 24.3850, 88.6001],
            ['জসিম মিয়া', '01062345606', 1, 'বাসা 2, কুমারপাড়া', 'ফার্মেসির উপরে', null, null],
        ] as [$name, $phone, $area, $address, $landmark, $lat, $lng]) {
            $row = ['name' => $name, 'phone' => $phone, 'area_id' => $areas[$area], 'address' => $address, 'landmark' => $landmark, 'lat' => $lat, 'lng' => $lng];
            $customers[] = ['customer_id' => $add('customers', $row + ['partner_id' => $p, 'verified_at' => $phone === '01062345606' ? null : now()])] + $row;
        }

        $number = 1030;
        $order = function (int $who, int $day, int $s, string $status, string $source, array $items, array $more = [], ?array $coupon = null) use (&$number, $p, $products, $customers, $slots, $staff, $tk, $add) {
            $lines = [];
            foreach ($items as $name => $qty) {
                $lines[] = $products[$name] + ['quantity' => $qty];
            }
            $slot = $slots[$s];
            $due = $more['due'] ?? 0;
            unset($more['due']);
            $totals = OrderTotals::of($lines, 20 * $tk, 1000 * $tk, $coupon);
            $done = $status === 'delivered';
            $finished = in_array($status, ['delivered', 'cancelled'], true) ? now()->addDays($day)->setTimeFromTimeString($slot['to']) : null;
            $id = $add('orders', $more + $customers[$who] + $totals + [
                'partner_id' => $p, 'number' => ++$number, 'status' => $status, 'source' => $source,
                'delivery_date' => now()->addDays($day)->toDateString(), 'slot_id' => $slot['id'], 'slot_name' => $slot['name'],
                'slot_starts_at' => $slot['from'], 'slot_ends_at' => $slot['to'], 'area_cost' => 20 * $tk,
                'finished_at' => $finished, 'final_total' => $done ? $totals['total'] : null, 'created_by' => $source === 'phone' ? $staff : null,
                'created_at' => now()->addDays(min($day, 0))->setTime(8, 0)->addMinutes($number % 60),
            ]);
            foreach ($lines as $line) {
                $add('order_items', $line + ['partner_id' => $p, 'order_id' => $id, 'taken' => $done ? $line['quantity'] : null]);
            }
            foreach ($source === 'web' ? array_unique(['new', $status]) : array_unique(['confirmed', $status]) as $event) {
                $add('order_events', ['partner_id' => $p, 'order_id' => $id, 'event' => $event, 'user_id' => $event === 'new' ? null : $staff]);
            }
            if ($due) {
                $add('customer_ledger', ['partner_id' => $p, 'customer_id' => $customers[$who]['customer_id'], 'order_id' => $id, 'amount' => $due * $tk,
                    'type' => 'order_due', 'entry_date' => now()->addDays($day)->toDateString(), 'created_at' => $finished]);
            }
        };

        // Past orders, some with money still due.
        $order(0, -6, 0, 'delivered', 'phone', ['চাল' => 5, 'ডিম' => 1], ['due' => 100]);
        $order(2, -4, 1, 'delivered', 'phone', ['মসুর ডাল' => 1, 'লবণ' => 2], ['due' => 230]);
        $order(3, -3, 0, 'delivered', 'web', ['চাল' => 10, 'সয়াবিন তেল' => 2]);
        $order(2, -1, 1, 'delivered', 'phone', ['দুধ' => 2], ['due' => 20]);
        $order(4, -1, 0, 'cancelled', 'phone', ['চিনি' => 2], ['cancel_reason' => 'গ্রাহক বাসায় ছিলেন না']);
        // Waiting for the partner.
        $order(1, 0, 1, 'confirmed', 'phone', ['সয়াবিন তেল' => 5]);
        $order(0, 0, 1, 'confirmed', 'phone', ['চাল' => 10]);
        $order(4, 0, 1, 'confirmed', 'phone', ['চাল' => 4], ['address' => 'বাসা 7, রোড 5', 'landmark' => 'স্কুলের পেছনে, টিনের গেট', 'lat' => null, 'lng' => null]);
        $order(4, 1, 0, 'confirmed', 'web', ['আটা' => 2, 'চিনি' => 1, 'চা পাতা' => 1]);
        // From the website: a different address for this order, and one with a coupon.
        $order(1, 1, 0, 'new', 'web', ['চাল' => 5, 'মসুর ডাল' => 2, 'ডিম' => 1], ['address' => 'বাসা 18, রোড 4', 'landmark' => 'ঈদগাহের পাশে', 'lat' => null, 'lng' => null]);
        $order(5, 1, 1, 'new', 'web', ['পোলাওর চাল' => 3, 'সরিষার তেল' => 1, 'সাবান' => 2],
            ['coupon_code' => 'স্বাগতম', 'coupon_type' => 'fixed', 'coupon_value' => 30 * $tk, 'coupon_min' => 500 * $tk, 'coupon_id' => $this->db->table('coupons')->min('id')],
            ['type' => 'fixed', 'value' => 30 * $tk, 'min' => 500 * $tk]);
        $this->db->statement("SELECT setval('app.order_numbers', ?)", [$number]);

        $q = $add('partners', ['name' => 'পদ্মা ডেলিভারি', 'owner_name' => 'মাহবুব আলম', 'phone' => '01012345679', 'free_delivery_min' => 1500 * $tk]);
        $add('users', ['role' => 'partner', 'partner_id' => $q, 'name' => 'মাহবুব আলম', 'phone' => '01012345679', 'password' => $hash]);
        $add('areas', ['partner_id' => $q, 'name' => 'কাজলা', 'delivery_cost' => 30 * $tk, 'boundary' => $box(24.3640, 88.6380)]);
        $add('slots', ['partner_id' => $q, 'name' => 'সন্ধ্যা', 'starts_at' => '18:00', 'ends_at' => '20:00', 'days' => '{0,1,2,3,4,5,6}']);
        foreach (['চাল' => 72, 'সয়াবিন তেল' => 188, 'মসুর ডাল' => 132, 'চিনি' => 120, 'লবণ' => 42, 'সাবান' => null] as $name => $price) {
            $add('products', ['partner_id' => $q, 'catalogue_id' => $catalogue[$name], 'selling_price' => $price ? $price * $tk : null]);
        }
    }
}
