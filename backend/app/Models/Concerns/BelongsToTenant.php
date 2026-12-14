<?php

namespace App\Models\Concerns;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tenant scoping for T05 domain models.
 *
 * Every model using this trait gets the fail-closed `TenantScope`. The scope
 * resolves the active tenant from `TenantContext` (set by the `tenant.context`
 * middleware or `TenantContext::runForTenant()`), never from request input.
 * Models that must be queried before a tenant is known (currently only
 * `Membership`, used to resolve the membership itself) override
 * `tenantScopeEnabled()` to opt out and must apply `forTenant()` explicitly.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        if (static::tenantScopeEnabled()) {
            static::addGlobalScope(new TenantScope);
        }
    }

    public static function tenantScopeEnabled(): bool
    {
        return true;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function scopeForTenant(Builder $query, string $tenantId): Builder
    {
        return $query->where($this->qualifyColumn('tenant_id'), $tenantId);
    }

    public function tenantId(): ?string
    {
        $tenantId = $this->getAttribute('tenant_id');

        return is_string($tenantId) ? $tenantId : null;
    }
}
