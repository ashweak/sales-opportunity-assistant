<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\User;
use App\Support\Audit;
use App\Support\RuleViolation;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

class TeamController extends Controller
{
    public function index()
    {
        return view('app.team', ['members' => Membership::with('user')->orderBy('id')->get(), 'b' => Tenant::business()]);
    }

    /** Owner adds a manager/staff account with an initial password to hand over in person. */
    public function store(Request $r)
    {
        $b = Tenant::business();
        if (Membership::count() >= $b->planLimits()['users']) {
            throw new RuleViolation('Your plan allows '.$b->planLimits()['users'].' users.');
        }
        $d = $r->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:190',
            'role' => 'required|in:manager,staff',
            'password' => ['nullable', Password::min(10)->letters()->numbers()],
        ]);
        $user = User::where('email', $d['email'])->first();
        if (! $user) {
            if (empty($d['password'])) {
                throw new RuleViolation('Set an initial password for this new account.');
            }
            $user = User::create(['name' => $d['name'], 'email' => $d['email'], 'password' => $d['password']]);
        }
        if (Membership::where('user_id', $user->id)->exists()) {
            throw new RuleViolation('That person is already on your team.');
        }
        $m = Membership::create(['business_id' => $b->id, 'user_id' => $user->id, 'role' => $d['role']]);
        Audit::log('team.added', $m, ['email' => $user->email, 'role' => $d['role']]);

        return back()->with('success', "{$user->name} added as {$d['role']}.");
    }

    public function update(Request $r, Membership $membership)
    {
        if ($membership->role === 'owner') {
            throw new RuleViolation('The owner role cannot be changed here.');
        }
        $role = $r->validate(['role' => 'required|in:manager,staff'])['role'];
        $membership->update(['role' => $role]);
        Audit::log('team.role_changed', $membership, ['role' => $role]);

        return back()->with('success', 'Role updated.');
    }

    public function destroy(Membership $membership)
    {
        if ($membership->role === 'owner') {
            throw new RuleViolation('The owner cannot be removed.');
        }
        // Revoke their sessions for this business by removing access; open assignments return to unassigned.
        \App\Models\Order::where('assigned_to', $membership->user_id)->whereIn('status', ['confirmed', 'preparing', 'ready'])->update(['assigned_to' => null]);
        $membership->delete();
        Audit::log('team.removed', $membership);

        return back()->with('success', 'Team member removed.');
    }
}
