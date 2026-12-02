<?php

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dashboard tenant resolution.
 *
 * The tenant is taken from the X-Tenant-ID header and must match the
 * authenticated user's own tenant. A mismatch is treated as "resource does not
 * exist" and returns 404 (never 403) so one tenant cannot even infer the
 * existence of another.
 *
 * The verified tenant id is pushed into TenantContext, which the global query
 * scope then uses to isolate every subsequent query in the request.
 */
class ResolveTenant
{
    public function __construct(private TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $headerTenant = $request->header('X-Tenant-ID');

        if ($headerTenant === null || $headerTenant === '') {
            abort(400, 'The X-Tenant-ID header is required.');
        }

        // Cross-tenant access is indistinguishable from "not found".
        if ((string) $headerTenant !== (string) $user->tenant_id) {
            abort(404);
        }

        $this->context->set((int) $user->tenant_id);

        return $next($request);
    }
}
