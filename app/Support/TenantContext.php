<?php

namespace App\Support;

/**
 * Holds the "current tenant" for the lifetime of a request or a queued job.
 *
 * This is the single source of truth the BelongsToTenant global scope reads
 * from. HTTP middleware sets it from the authenticated user / sensor key, and
 * every queued job re-establishes it explicitly so tenant isolation is never
 * lost in background work.
 */
class TenantContext
{
    protected ?int $tenantId = null;

    public function set(?int $tenantId): void
    {
        $this->tenantId = $tenantId;
    }

    public function id(): ?int
    {
        return $this->tenantId;
    }

    public function has(): bool
    {
        return $this->tenantId !== null;
    }

    public function clear(): void
    {
        $this->tenantId = null;
    }

    /**
     * Run a callback with a given tenant as the active context, restoring the
     * previous context afterwards. Used by cross-tenant scheduled jobs.
     */
    public function run(int $tenantId, callable $callback): mixed
    {
        $previous = $this->tenantId;
        $this->tenantId = $tenantId;

        try {
            return $callback();
        } finally {
            $this->tenantId = $previous;
        }
    }
}
