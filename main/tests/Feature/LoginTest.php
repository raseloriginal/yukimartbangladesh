<?php

namespace Tests\Feature;

use App\Services\LoginService;
use Illuminate\Support\Str;
use Tests\TestCase;

class LoginTest extends TestCase
{
    private function attempt(string $phone, string $password, string $ip = '10.0.0.1')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->from('/partner/login')->post('/partner/login', ['phone' => $phone, 'password' => $password]);
    }

    public function test_login_takes_bangla_digits_and_the_grouped_password(): void
    {
        $this->shop();
        $this->attempt('+৮৮০ ১০১০-০০০০০১', '৪৮২৬-১৫৯৩')->assertRedirect('/partner/orders');
        $this->assertAuthenticated();
        $this->get('/partner')->assertRedirect('/partner/orders');
        $this->get('/partner/orders')->assertOk();
    }

    public function test_a_wrong_password_and_an_unknown_number_look_the_same(): void
    {
        $this->shop();
        foreach (['01010000001', '01077777777'] as $phone) {
            $this->attempt($phone, '00000000')->assertSessionHas('error', t('login.wrong'));
        }
        $this->assertGuest();
    }

    public function test_too_many_wrong_passwords_block_the_phone_and_say_when_to_try_again(): void
    {
        $this->shop();
        for ($i = 0; $i < LoginService::PER_PHONE; $i++) {
            $this->attempt('01010000001', '00000000', "10.0.0.$i");
        }
        $this->attempt('01010000001', self::PASSWORD, '10.0.1.1')->assertSessionHas('error', t('login.too_many', ['minutes' => 15, 'time' => '9:15']));
        $this->assertGuest();
        $this->travel(16)->minutes();
        $this->attempt('01010000001', self::PASSWORD)->assertRedirect('/partner/orders');
        $this->assertAuthenticated();
    }

    public function test_too_many_wrong_passwords_block_the_ip_across_phones(): void
    {
        $this->shop();
        for ($i = 0; $i < LoginService::PER_IP; $i++) {
            $this->attempt('010999'.str_pad((string) $i, 5, '0', STR_PAD_LEFT), '00000000');
        }
        $this->attempt('01010000001', self::PASSWORD)->assertSessionHas('error');
        $this->assertGuest();
        $this->attempt('01010000001', self::PASSWORD, '10.0.0.2')->assertRedirect('/partner/orders');
    }

    public function test_a_switched_off_person_or_partner_is_locked_out_at_once(): void
    {
        $one = $this->shop();
        $this->actingAs($one->staff)->get('/partner/orders')->assertOk();
        $this->owner()->table('users')->where('id', $one->staff->id)->update(['active' => false]);
        $this->get('/partner/orders')->assertRedirect('/partner/login');

        $this->owner()->table('partners')->update(['active' => false]);
        $this->attempt('01010000001', self::PASSWORD)->assertSessionHas('error', t('login.switched_off'));
    }

    public function test_the_partner_adds_people_with_an_8_digit_password_shown_once(): void
    {
        $one = $this->shop();
        $key = (string) Str::uuid();
        $new = ['name' => 'রিনা', 'phone' => '০১০৫৫৫৫৫৫৫৫'];
        $reply = $this->save($one->owner, '/partner/team', $new, $key)->assertOk();
        $password = $reply->json('login.password');
        $this->assertMatchesRegularExpression('/^\d{4}-\d{4}$/', $password);
        $this->assertStringNotContainsString(str_replace('-', '', $password), json_encode($this->owner()->table('idempotency_keys')->get()));

        // The same tap again adds nobody and shows no wrong password.
        $this->save($one->owner, '/partner/team', $new, $key)->assertUnprocessable()->assertJson(['message' => t('errors.already_added')]);
        $this->assertSame(1, $this->owner()->table('users')->where('phone', '01055555555')->count());
        $this->save($one->owner, '/partner/team', $new)->assertJsonValidationErrorFor('phone');

        $this->post('/logout');
        $this->attempt('01055555555', $password)->assertRedirect('/trip');
        $this->assertAuthenticated();
    }

    public function test_a_new_password_replaces_the_old_one(): void
    {
        $one = $this->shop();
        $password = $this->save($one->owner, "/partner/people/{$one->man->id}/new-password")->assertOk()->json('login.password');
        $this->post('/logout');
        $this->attempt('01012000001', self::PASSWORD)->assertSessionHas('error', t('login.wrong'));
        $this->attempt('01012000001', $password)->assertRedirect('/trip');
    }

    /** The live server keeps the routes in a cache, which needs a different name for each. */
    public function test_the_routes_can_be_cached(): void
    {
        $this->assertNotEmpty(app('router')->getRoutes()->compile()['compiled']);
    }
}
