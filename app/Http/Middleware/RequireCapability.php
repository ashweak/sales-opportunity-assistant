<?php

namespace App\Http\Middleware;

use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;

class RequireCapability
{
    public function handle(Request $request, Closure $next, string $capability)
    {
        if (! Tenant::can($capability)) {
            abort(403, 'Your role does not allow this action.');
        }

        return $next($request);
    }
}
