<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $res = $next($request);
        $res->headers->set('X-Content-Type-Options', 'nosniff');
        $res->headers->set('X-Frame-Options', 'DENY');
        $res->headers->set('Referrer-Policy', 'same-origin');
        if ($request->is('app/*', 'app', 'r/*', 'admin*')) {
            $res->headers->set('Cache-Control', 'no-store, private');
        }

        return $res;
    }
}
