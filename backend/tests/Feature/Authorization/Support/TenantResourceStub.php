<?php

namespace Tests\Feature\Authorization\Support;

use App\Models\Concerns\TenantResource;

final class TenantResourceStub implements TenantResource
{
    public function __construct(private readonly ?string $tenantId) {}

    public function tenantId(): ?string
    {
        return $this->tenantId;
    }
}
