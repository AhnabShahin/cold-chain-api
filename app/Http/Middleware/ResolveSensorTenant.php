<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reading-ingestion tenant resolution.
 *
 * Sensors are not users: they authenticate with the tenant's sensor API key
 * sent in the X-Sensor-Key header. The key is looked up by its SHA-256 hash
 * (the raw key is never stored), and the owning tenant is pushed into
 * TenantContext.
 */
class ResolveSensorTenant
{
    public function __construct(private TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $rawKey = $request->header('X-Sensor-Key');

        if (! $rawKey) {
            abort(401, 'Missing sensor API key.');
        }

        $tenant = Tenant::query()
            ->where('sensor_api_key_hash', Tenant::hashSensorApiKey($rawKey))
            ->first();

        if (! $tenant) {
            abort(401, 'Invalid sensor API key.');
        }

        $this->context->set($tenant->id);
        $request->attributes->set('tenant', $tenant);

        return $next($request);
    }
}
