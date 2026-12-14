<?php

namespace App\Models\Concerns;

use App\Models\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Fail-closed tenant scope for domain aggregates.
 *
 * - A trusted context limits every query to that tenant.
 * - No trusted context returns no rows (HTTP, console, queue, tests).
 * - Only an explicit `TenantContext::runWithoutTenant()` /
 *   `withoutTenantScope()` system bypass may see all tenants. Seeders and
 *   legacy system-level tests use that bypass deliberately; production/jobs
 *   must use `runForTenant()`/`enforce()` or return zero rows.
 */
final class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (TenantContext::isBypassed()) {
            return;
        }

        if (TenantContext::hasTenant()) {
            $builder->where($model->qualifyColumn('tenant_id'), TenantContext::tenantId());

            return;
        }

        $builder->whereRaw('1 = 0');
    }
}
