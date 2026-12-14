<?php

namespace Tests\Feature\Http;

use App\Models\Membership;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Feature\Foundation\FoundationTestCase;

/**
 * Base for T08 HTTP feature tests. These tests must only ever run against an
 * isolated SQLite :memory: database; the guard refuses anything else so the
 * development MySQL schema is never migrated or truncated.
 */
abstract class HttpTestCase extends FoundationTestCase
{
    use RefreshDatabase {
        refreshDatabase as protected refreshDatabaseWithMigrations;
    }

    public function refreshDatabase(): void
    {
        $this->assertSqliteInMemoryDatabase();

        TenantContext::clear();
        $this->refreshDatabaseWithMigrations();
    }

    protected function setUp(): void
    {
        parent::setUp();

        TenantContext::clear();
    }

    protected function tearDown(): void
    {
        TenantContext::clear();

        parent::tearDown();
    }

    protected function makeTenant(string $name = 'Tenant Uji'): Tenant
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
    protected function makeMember(Tenant $tenant, string $role = 'Employee'): array
    {
        $user = User::factory()->create();

        $membership = Membership::factory()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);

        return [$user, $membership];
    }

    /**
     * @return array<string, int|string>
     */
    protected function sessionContext(Tenant $tenant, Membership $membership, string $role = 'Employee'): array
    {
        return [
            'auth.tenant_id' => $tenant->id,
            'auth.membership_id' => $membership->id,
            'auth.tenant_name' => $tenant->name,
            'auth.membership_role' => $role,
            'auth.authenticated_at' => now()->getTimestamp(),
            'auth.absolute_expires_at' => now()->addHour()->getTimestamp(),
        ];
    }

    private function assertSqliteInMemoryDatabase(): void
    {
        $connection = (string) config('database.default');
        $database = (string) config("database.connections.{$connection}.database");
        $driver = DB::connection($connection)->getDriverName();

        if ($driver !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException(sprintf(
                'Refusing to run T08 HTTP tests against %s/%s (driver %s). '
                .'Use APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory:; never the dev MySQL database.',
                $connection,
                $database,
                $driver,
            ));
        }
    }
}
