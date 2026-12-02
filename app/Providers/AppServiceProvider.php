<?php

namespace App\Providers;

use App\Support\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One tenant context per request / job lifecycle.
        $this->app->singleton(TenantContext::class);
    }

    public function boot(): void
    {
        // Composite unique keys (e.g. users: tenant_id + email) exceed MySQL's
        // index byte limit with utf8mb4's 4-bytes-per-char default. Capping the
        // default string length keeps those keys within bounds across MySQL
        // versions without weakening the constraints.
        Schema::defaultStringLength(191);

        $this->configureRateLimiters();
    }

    protected function configureRateLimiters(): void
    {
        // Dashboard API: per authenticated user (falls back to IP).
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)->by(
                $request->user()?->id ?: $request->ip()
            );
        });

        // Reading ingestion is high-volume and must be protected separately.
        // Keyed by the sensor API key so one tenant cannot starve another.
        RateLimiter::for('readings', function (Request $request) {
            $key = $request->header('X-Sensor-Key', $request->ip());

            return Limit::perMinute((int) config('coldchain.readings_rate_limit', 600))
                ->by(sha1((string) $key));
        });
    }
}
