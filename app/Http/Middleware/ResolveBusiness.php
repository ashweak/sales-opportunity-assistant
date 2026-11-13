<?php

namespace App\Http\Middleware;

use App\Models\Business;
use App\Services\OrderService;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;

/**
 * Establishes the tenant for /app routes from the user's membership (or an active,
 * owner-granted support permission for platform admins), and enforces MFA.
 */
class ResolveBusiness
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if ($user->hasMfa() && ! $request->session()->get('mfa_passed')) {
            return redirect()->route('mfa.challenge');
        }

        // Support access (time-limited, logged, read-only)
        if ($sid = $request->session()->get('support_business_id')) {
            $b = Business::find($sid);
            if ($user->is_platform_admin && $b && $b->activeSupportGrant()) {
                Tenant::set($b, 'support');
                view()->share('tenant', $b);
                view()->share('role', 'support');

                return $next($request);
            }
            $request->session()->forget('support_business_id');
        }

        $memberships = $user->businesses()->get();
        if ($memberships->isEmpty()) {
            return $user->is_platform_admin ? redirect()->route('admin.index') : redirect()->route('onboarding');
        }
        $b = $memberships->firstWhere('id', $user->current_business_id) ?? $memberships->first();
        if ($user->current_business_id !== $b->id) {
            $user->forceFill(['current_business_id' => $b->id])->save();
        }
        Tenant::set($b, $b->pivot->role);
        view()->share('tenant', $b);
        view()->share('role', $b->pivot->role);
        view()->share('myBusinesses', $memberships);

        // Pending-approval deadline enforced even if the scheduler has not run.
        OrderService::expireDue($b->id);

        return $next($request);
    }
}
