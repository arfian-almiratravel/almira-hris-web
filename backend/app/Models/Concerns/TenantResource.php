<?php

namespace App\Models\Concerns;

/**
 * Contract for every tenant-owned aggregate that participates in Policy checks.
 *
 * T11–T15 models implement this interface (directly or through a small
 * adapter) so policies can prove tenant isolation without trusting request
 * input. Existing Eloquent models also expose `tenant_id`; the policy base
 * class falls back to that attribute for T05 models.
 */
interface TenantResource
{
    public function tenantId(): ?string;
}
