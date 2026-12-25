<?php

namespace App\Services;

use App\Exceptions\UserError;
use App\Models\CollectionPoint;
use App\Models\Partner;
use App\Models\User;
use App\Support\DbUser;
use App\Support\Limit;
use App\Support\Once;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class LoginService
{
    public const WINDOW_SECONDS = 15 * 60;

    public const PER_PHONE = 5;

    // Many phones share one mobile IP address in Bangladesh, so this is looser.
    public const PER_IP = 30;

    public function __construct(private Limit $limit) {}

    public function attempt(string $phone, string $password, string $ip): void
    {
        $byPhone = 'login:phone:'.$phone;
        $byIp = 'login:ip:'.$ip;

        // Count first and undo on success, so parallel guesses cannot slip past the limit.
        if ($minutes = $this->limit->hit([$byPhone => self::PER_PHONE, $byIp => self::PER_IP], self::WINDOW_SECONDS)) {
            throw new UserError(t('login.too_many', ['minutes' => $minutes, 'time' => clock(now()->addMinutes($minutes))]));
        }

        $provider = Auth::getProvider();
        $user = $provider->retrieveByCredentials(['phone' => $phone]);
        // An unknown number takes as long to check as a known one.
        $right = Hash::check($password, $user?->password ?? '$2y$12$eyDKoCXRdTLcToic5/IV7e7iIWKj1d6flhmBEyWUHb8xKDLFKGdme');
        if (! $user || ! $right) {
            DbUser::set(null);
            throw new UserError(t('login.wrong'));
        }
        if (! $user->canUseApp()) {
            DbUser::set(null);
            throw new UserError(t('login.switched_off'));
        }

        $this->limit->clear($byPhone);
        $this->limit->forgive($byIp, self::WINDOW_SECONDS);
        Auth::login($user);
    }

    /** Adds staff or a delivery man. Returns the password, which is never stored or shown again. */
    public function addPerson(string $key, string $role, string $name, string $phone): string
    {
        return $this->withPassword(fn (string $password) => Once::run($key, 'person.add', fn () => $this->create($role, $name, $phone, $password)));
    }

    public function addSupplier(string $key, array $point): string
    {
        return $this->withPassword(fn (string $password) => Once::run($key, 'supplier.add', function () use ($point, $password) {
            $supplier = CollectionPoint::create(['kind' => 'supplier', ...$point]);

            return $this->create('supplier', $point['name'], $point['phone'], $password, $supplier->id);
        }));
    }

    /** The admin adds a partner: the business and its login. */
    public function addPartner(string $key, array $partner): string
    {
        return $this->withPassword(fn (string $password) => Once::run($key, 'partner.add', function () use ($partner, $password) {
            $business = Partner::create($partner);

            return $this->create('partner', $partner['owner_name'], $partner['phone'], $password, partner: $business->id);
        }));
    }

    public function newPassword(User $user): string
    {
        $password = $this->makePassword();
        $user->update(['password' => $password]);

        return $password;
    }

    private function create(string $role, string $name, string $phone, string $password, ?int $point = null, ?int $partner = null): int
    {
        return User::create([...($partner ? ['partner_id' => $partner] : []), 'role' => $role, 'name' => $name, 'phone' => $phone, 'password' => $password, 'point_id' => $point])->id;
    }

    /** A retry finds the person already added, but this time's password is not theirs: ask for a new one. */
    private function withPassword(callable $add): string
    {
        $password = $this->makePassword();
        try {
            $id = $add($password);
        } catch (UniqueConstraintViolationException $e) {
            if (str_contains($e->getMessage(), 'partners_slug')) {
                throw new UserError(t('errors.slug_taken'), 'slug');
            }
            throw new UserError(t('errors.phone_taken'), 'phone');
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'slug_not_reserved')) {
                throw new UserError(t('errors.slug_taken'), 'slug');
            }
            throw $e;
        }
        if (! Hash::check($password, User::findOrFail($id)->password)) {
            throw new UserError(t('errors.already_added'));
        }

        return $password;
    }

    public function makePassword(): string
    {
        return str_pad((string) random_int(0, 99_999_999), 8, '0', STR_PAD_LEFT);
    }
}
