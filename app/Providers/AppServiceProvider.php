<?php

namespace App\Providers;

use App\Support\CurrentBusiness;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One active business per request; never shared across requests or queue jobs.
        $this->app->scoped(CurrentBusiness::class);
    }

    public function boot(): void
    {
        // Vendra Control sign-in, step-up and recovery: each attempt is two requests (options + answer).
        \Illuminate\Support\Facades\RateLimiter::for('control-login', fn (\Illuminate\Http\Request $r) => [
            \Illuminate\Cache\RateLimiting\Limit::perMinute((int) config('control.login_per_minute'))->by('control-m:'.$r->ip()),
            \Illuminate\Cache\RateLimiting\Limit::perHour((int) config('control.login_per_hour'))->by('control-h:'.$r->ip()),
        ]);

        \Illuminate\Support\Facades\Mail::extend('brevo', fn (array $config) => new \App\Mail\BrevoTransport((string) ($config['key'] ?? '')));

        Paginator::defaultView('pagination.vendra');
        Paginator::defaultSimpleView('pagination.vendra');

        // <img src="…" @srcset($path, '(min-width: 1024px) 33vw, 100vw')> adds the smaller copies of an upload.
        \Illuminate\Support\Facades\Blade::directive('srcset', fn (string $args) => "<?php echo \\App\\Services\\ImageStore::attrs($args); ?>");
    }
}
