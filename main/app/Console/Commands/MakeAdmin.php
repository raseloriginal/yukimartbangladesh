<?php

namespace App\Console\Commands;

use App\Services\LoginService;
use App\Support\Input;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** The first login has nobody to create it, so it is made here on the server. */
class MakeAdmin extends Command
{
    protected $signature = 'yukimart:admin {phone} {name=অ্যাডমিন}';

    protected $description = 'Add the Super Admin login, or give an existing one a new password';

    public function handle(LoginService $logins): int
    {
        $phone = Input::phone($this->argument('phone'));
        if (! preg_match('/^01\d{9}$/', $phone)) {
            $this->error('The phone number must have 11 digits and start with 01.');

            return self::FAILURE;
        }
        $users = DB::connection('owner')->table('users');
        $user = (clone $users)->where('phone', $phone)->first();
        if ($user && $user->role !== 'admin') {
            $this->error('This number already has another login. Use a different number.');

            return self::FAILURE;
        }
        $password = $logins->makePassword();
        $users->updateOrInsert(['phone' => $phone], ['role' => 'admin', 'name' => $user->name ?? $this->argument('name'), 'password' => Hash::make($password), 'active' => true]);
        $this->info(($user ? 'New password' : 'Admin added. Password')." for $phone: $password");
        $this->line('It is not shown again.');

        return self::SUCCESS;
    }
}
