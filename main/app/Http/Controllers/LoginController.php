<?php

namespace App\Http\Controllers;

use App\Services\LoginService;
use App\Support\Input;
use Illuminate\Http\Request;

/** Each panel has its own address: /admin, /partner, /delivery and /supplier. The login decides whose data it shows. */
class LoginController extends Controller
{
    /** /admin, /partner and /delivery themselves. */
    public function open(Request $request)
    {
        return redirect($this->mine($request, $request->path()) ?? route('login', $request->path()));
    }

    /** Someone logged in to another panel may log in here as someone else. */
    public function show(Request $request, string $panel)
    {
        $home = $this->mine($request, $panel);

        return $home ? redirect($home) : view('login', ['panel' => $panel]);
    }

    public function login(Request $request, LoginService $login)
    {
        $this->check($request, ['phone' => ['required', $this->phoneRule()], 'password' => ['required', 'string', 'max:100']]);
        $login->attempt(Input::phone($request->phone), Input::password($request->password), $request->ip());
        $request->session()->regenerate();

        return redirect($request->user()->home());
    }

    public function logout(Request $request)
    {
        $panel = $request->user()->panel();
        auth()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login', $panel);
    }

    private function mine(Request $request, string $panel): ?string
    {
        return $request->user()?->panel() === $panel ? $request->user()->home() : null;
    }
}
