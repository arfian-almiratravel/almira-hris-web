<?php

namespace Tests\Feature\Audit;

use App\Models\Membership;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Models\User;
use App\Services\Outbox\OutboxHandlerRegistry;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Foundation\FoundationTestCase;

/**
 * SQLite feature base for audit/outbox/idempotency.
 *
 * Uses DatabaseMigrations (not RefreshDatabase) so `DB::transaction()` inside a
 * test is the outermost transaction: commit/rollback hooks such as
 * `DB::afterCommit()` actually fire. RefreshDatabase wraps each test in a
 * transaction, which would make after-commit/rollback assertions meaningless.
 */
abstract class AuditTestCase extends FoundationTestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        // Audit/outbox tests are trusted system-level fixtures. Explicit
        // tenant-context tests call TenantContext::set() which disables this
        // bypass for the scoped assertions.
        TenantContext::withoutTenantScope();
        OutboxHandlerRegistry::flush();
        Storage::fake('local');

        $this->seed(PermissionSeeder::class);
    }

    protected function tearDown(): void
    {
        OutboxHandlerRegistry::flush();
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

    /**
     * @return array{0: User, 1: Membership}
     */
    protected function makeMember(Tenant $tenant, string $role = 'Admin'): array
    {
        $user = User::factory()->create();

        $membership = Membership::factory()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        $membership->syncRoles([$role]);

        return [$user, $membership];
    }
}
