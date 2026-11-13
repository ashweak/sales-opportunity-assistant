<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $r)
    {
        $data = $r->validate(['email' => 'required|email', 'password' => 'required|string']);
        if (! Auth::attempt($data, $r->boolean('remember'))) {
            return back()->withInput($r->only('email'))->with('error', 'Email or password is incorrect.');
        }
        $r->session()->regenerate();
        \App\Support\Audit::log('auth.login', null, [], null);

        if ($r->user()->hasMfa()) {
            return redirect()->route('mfa.challenge');
        }

        return redirect()->intended(route('app.overview'));
    }

    public function showRegister()
    {
        return view('auth.register');
    }

    public function register(Request $r)
    {
        $data = $r->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:190|unique:users,email',
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ]);
        $user = User::create($data);
        Auth::login($user);
        $r->session()->regenerate();

        return redirect()->route('onboarding');
    }

    public function logout(Request $r)
    {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function showMfa(Request $r)
    {
        if (! $r->user()->hasMfa() || $r->session()->get('mfa_passed')) {
            return redirect()->route('app.overview');
        }

        return view('auth.mfa');
    }

    public function verifyMfa(Request $r)
    {
        $r->validate(['code' => 'required|string']);
        if (! Totp::verify($r->user()->mfa_secret, $r->input('code'))) {
            return back()->with('error', 'That code did not match. Enter the current 6-digit code from your authenticator app.');
        }
        $r->session()->put('mfa_passed', true);
        $r->session()->regenerate();

        return redirect()->intended(route('app.overview'));
    }
}
