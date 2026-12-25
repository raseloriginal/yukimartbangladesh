<?php

namespace App\Http\Controllers;

use App\Services\LoginService;
use App\Support\Input;
use Illuminate\Http\Request;

class LoginController extends Controller
{
    public function show()
    {
        return view('login');
    }

    public function login(Request $request, LoginService $login)
    {
        $this->check($request, ['phone' => ['required', $this->phoneRule()], 'password' => ['required', 'string', 'max:100']]);
        $login->attempt(Input::phone($request->phone), Input::password($request->password), $request->ip());
        $request->session()->regenerate();

        return redirect('/');
    }

    public function logout(Request $request)
    {
        auth()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /** Everyone logs in on one page, then goes to their own panel. */
    public function home(Request $request)
    {
        return match ($request->user()?->role) {
            null => redirect()->route('login'),
            'partner', 'staff' => redirect()->route('orders'),
            'delivery_man' => redirect()->route('trips.mine'),
            'supplier' => redirect()->route('supplier'),
            'admin' => redirect()->route('admin.partners'),
        };
    }
}
