<?php

namespace App\Providers;

use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Tenant::class, fn () => new Tenant);
    }

    public function boot(): void
    {
        Blade::directive('money', fn ($e) => "<?php echo e(\\App\\Support\\Money::format($e)); ?>");
        Blade::if('cap', fn (string $c) => Tenant::can($c));

        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(5)->by(strtolower((string) $r->input('email')).'|'.$r->ip()),
            Limit::perMinute(20)->by($r->ip()),
        ]);
        // Guest order requests: throttle per IP and per offer (reservation-spam protection)
        RateLimiter::for('orders', fn (Request $r) => [
            Limit::perMinute(5)->by('ip:'.$r->ip()),
            Limit::perHour(30)->by('ip-h:'.$r->ip()),
            Limit::perMinute(30)->by('offer:'.$r->route('token')),
        ]);
        RateLimiter::for('ai', fn (Request $r) => Limit::perMinute(10)->by('ai:'.$r->user()?->id));
    }
}
