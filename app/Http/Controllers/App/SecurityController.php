<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class SecurityController extends Controller
{
    public function show(Request $r)
    {
        $user = $r->user();
        $secret = $r->session()->get('mfa_setup_secret');
        if (! $user->hasMfa() && ! $secret) {
            $secret = Totp::secret();
            $r->session()->put('mfa_setup_secret', $secret);
        }
        $uri = $secret ? Totp::uri($secret, $user->email, config('app.name')) : null;
        $sessions = config('session.driver') === 'database'
            ? DB::table('sessions')->where('user_id', $user->id)->orderByDesc('last_activity')->get() : collect();

        return view('app.security', compact('user', 'secret', 'uri', 'sessions'));
    }

    public function enable(Request $r)
    {
        $r->validate(['code' => 'required|string']);
        $secret = $r->session()->get('mfa_setup_secret');
        if (! $secret || ! Totp::verify($secret, $r->input('code'))) {
            return back()->with('error', 'That code did not match. Scan the QR code again and enter the current code.');
        }
        $r->user()->forceFill(['mfa_secret' => $secret, 'mfa_enabled_at' => now()])->save();
        $r->session()->forget('mfa_setup_secret');
        $r->session()->put('mfa_passed', true);
        Audit::log('security.mfa_enabled');

        return back()->with('success', 'Two-step verification is on.');
    }

    public function disable(Request $r)
    {
        $r->validate(['password' => 'required|current_password']);
        $r->user()->forceFill(['mfa_secret' => null, 'mfa_enabled_at' => null])->save();
        Audit::log('security.mfa_disabled');

        return back()->with('success', 'Two-step verification is off. Live use requires it for the owner.');
    }

    public function logoutOthers(Request $r)
    {
        $r->validate(['password' => 'required|current_password']);
        Auth::logoutOtherDevices($r->input('password'));
        if (config('session.driver') === 'database') {
            DB::table('sessions')->where('user_id', $r->user()->id)->where('id', '!=', $r->session()->getId())->delete();
        }
        Audit::log('security.sessions_revoked');

        return back()->with('success', 'Signed out of all other sessions.');
    }
}
