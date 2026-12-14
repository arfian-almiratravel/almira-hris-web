<?php

namespace Tests\Feature\Files;

use App\Models\Employee;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Services\Files\FileOwnerRegistry;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Foundation\FoundationTestCase;

abstract class FilesTestCase extends FoundationTestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        TenantContext::clear();
        Storage::fake('local');

        FileOwnerRegistry::flush();
        // T10 has no leave/report models yet; Employee is a real tenant-owned
        // model used to prove owner/tenant verification. T14/T15 register their
        // own owner types.
        FileOwnerRegistry::register('employee', Employee::class);
    }

    protected function tearDown(): void
    {
        FileOwnerRegistry::flush();
        TenantContext::clear();

        parent::tearDown();
    }

    protected function makeTenant(string $name = 'Tenant Alpha'): Tenant
    {
        return Tenant::factory()->create([
            'name' => $name,
            'timezone' => 'Asia/Jakarta',
            'status' => 'active',
        ]);
    }

    protected function actAsTenant(Tenant $tenant): void
    {
        TenantContext::set($tenant->id, null, $tenant->timezone);
    }

    protected function makeOwner(Tenant $tenant, string $number = 'EMP-001'): Employee
    {
        return Employee::factory()->create([
            'tenant_id' => $tenant->id,
            'employee_number' => $number,
            'full_name' => 'Synthetic Owner',
            'status' => 'active',
            'version' => 1,
        ]);
    }
}
