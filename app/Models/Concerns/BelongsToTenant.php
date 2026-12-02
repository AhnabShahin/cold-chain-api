<?php

namespace App\Models\Concerns;

use App\Models\Scopes\TenantScope;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Applied to every tenant-owned model. It does two things:
 *
 *  1. Adds a global scope that constrains ALL queries to the current tenant
 *     (resolved from TenantContext). Because it is a global scope it also
 *     protects route-model binding — a foreign id simply resolves to "no row",
 *     which Laravel turns into a 404 (never a 403), exactly as required.
 *
 *  2. Auto-fills tenant_id on create, so business logic can never accidentally
 *     write a row into the wrong tenant.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope());

        static::creating(function (Model $model): void {
            if (empty($model->tenant_id)) {
                $context = app(TenantContext::class);
                if ($context->has()) {
                    $model->tenant_id = $context->id();
                }
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Tenant::class);
    }

    /**
     * Escape hatch for the rare query that must bypass the tenant scope
     * (e.g. the cross-tenant offline-detection sweep). Use deliberately.
     */
    public function scopeWithoutTenantScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope(TenantScope::class);
    }
}
