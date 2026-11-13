<?php

use App\Support\RuleViolation;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'business' => \App\Http\Middleware\ResolveBusiness::class,
            'cap' => \App\Http\Middleware\RequireCapability::class,
            'platform' => \App\Http\Middleware\PlatformAdmin::class,
        ]);
        $middleware->web(append: [\App\Http\Middleware\SecurityHeaders::class]);
        // Tenant must be resolved BEFORE route-model binding so bound IDs are business-scoped.
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\SubstituteBindings::class,
            prepend: \App\Http\Middleware\ResolveBusiness::class,
        );
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('app.overview'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Business-rule refusals go back to the form with a clear message, never a stack trace.
        $exceptions->render(function (RuleViolation $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage(), 'problems' => $e->problems], 422);
            }

            return back()->withInput()->with('error', $e->getMessage())->with('problems', $e->problems);
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
