<?php

namespace App\Support;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;

/** Finds the user by phone, and tells PostgreSQL who they are before reading their row. */
class UserProvider extends EloquentUserProvider
{
    public function retrieveById($identifier)
    {
        DbUser::set((int) $identifier);

        return parent::retrieveById($identifier);
    }

    public function retrieveByCredentials(array $credentials)
    {
        $id = DB::scalar('SELECT app.login_id(?)', [$credentials['phone'] ?? '']);

        return $id ? $this->retrieveById($id) : null;
    }

    public function retrieveByToken($identifier, $token)
    {
        return null; // no "remember me"
    }

    public function updateRememberToken(Authenticatable $user, $token) {}

    public function rehashPasswordIfRequired(Authenticatable $user, array $credentials, bool $force = false) {}
}
