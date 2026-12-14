<?php

namespace Tests\Feature\Authorization;

use App\Models\Employee;
use App\Models\EmploymentAssignment;
use App\Models\JobPosition;
use App\Models\Membership;
use App\Models\OrgUnit;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Feature\Foundation\FoundationTestCase;

abstract class AuthorizationTestCase extends FoundationTestCase
{
    use RefreshDatabase {
        refreshDatabase as protected refreshDatabaseWithMigrations;
    }

    /**
     * Safety guard: these feature tests must never migrate/refresh a MySQL
     * database. Refuse to run unless both the process environment and the
     * resolved Laravel connection point at SQLite :memory:.
     *
     * The explicit env command is:
     * APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory:
     * SESSION_DRIVER=array CACHE_STORE=array
     * MAIL_MAILER=array QUEUE_CONNECTION=sync
     */
    public function refreshDatabase(): void
    {
        $this->assertSqliteInMemoryDatabase();

        $this->refreshDatabaseWithMigrations();
    }

    protected function setUp(): void
    {
        parent::setUp();

        TenantContext::clear();
        $this->seed(PermissionSeeder::class);
    }

    protected function tearDown(): void
    {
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

    protected function makeEmployee(
        Tenant $tenant,
        string $number = 'EMP-001',
        string $name = 'Synthetic Employee',
        string $status = 'active',
    ): Employee {
        return Employee::factory()->create([
            'tenant_id' => $tenant->id,
            'employee_number' => $number,
            'full_name' => $name,
            'status' => $status,
            'version' => 1,
        ]);
    }

    protected function makeAssignment(
        Tenant $tenant,
        Employee $employee,
        ?Employee $manager = null,
    ): EmploymentAssignment {
        // Factory helpers resolve related rows; wrap the trusted fixture setup
        // in the explicit no-tenant bypass. Policy checks still run fail-closed.
        return TenantContext::runWithoutTenant(function () use ($tenant, $employee, $manager): EmploymentAssignment {
            $orgUnit = OrgUnit::factory()->create(['tenant_id' => $tenant->id]);
            $jobPosition = JobPosition::factory()->create(['tenant_id' => $tenant->id]);

            return EmploymentAssignment::factory()->create([
                'tenant_id' => $tenant->id,
                'employee_id' => $employee->id,
                'org_unit_id' => $orgUnit->id,
                'job_position_id' => $jobPosition->id,
                'job_level_id' => null,
                'grade_id' => null,
                'manager_employee_id' => $manager?->id,
                'effective_from' => '2020-01-01',
                'effective_to' => null,
            ]);
        });
    }

    /**
     * @return array{0: User, 1: Membership}
     */
    protected function makeMember(
        Tenant $tenant,
        string $role,
        ?Employee $employee = null,
        string $membershipStatus = 'active',
        string $userStatus = 'active',
    ): array {
        $user = User::factory()->create(['status' => $userStatus]);

        $membership = Membership::factory()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'employee_id' => $employee?->id,
            'status' => $membershipStatus,
            'joined_at' => $membershipStatus === 'active' ? now() : null,
        ]);

        $membership->syncRoles([$role]);

        return [$user, $membership];
    }

    protected function activate(User $user, Membership $membership): void
    {
        $this->actingAs($user);
        TenantContext::set($membership->tenant_id, $membership, 'Asia/Jakarta');
    }

    protected function tomorrow(): string
    {
        return now('Asia/Jakarta')->addDay()->toDateString();
    }

    protected function yesterday(): string
    {
        return now('Asia/Jakarta')->subDay()->toDateString();
    }

    private function assertSqliteInMemoryDatabase(): void
    {
        $envConnection = $this->envValue('DB_CONNECTION');
        $envDatabase = $this->envValue('DB_DATABASE');

        if ($envConnection !== 'sqlite' || $envDatabase !== ':memory:') {
            throw new RuntimeException(
                'Refusing to run T07 Feature Authorization tests without explicit SQLite :memory: env. '
                .'Run with APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: '
                .'SESSION_DRIVER=array CACHE_STORE=array MAIL_MAILER=array QUEUE_CONNECTION=sync. '
                ."Saw DB_CONNECTION={$envConnection}, DB_DATABASE={$envDatabase}.",
            );
        }

        $connection = (string) config('database.default');
        $database = (string) config("database.connections.{$connection}.database");
        $driver = DB::connection($connection)->getDriverName();

        if ($driver !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException(sprintf(
                'Refusing to run T07 Feature Authorization tests against %s/%s (driver %s). '
                .'Use an isolated SQLite :memory: database; never the dev MySQL database.',
                $connection,
                $database,
                $driver,
            ));
        }
    }

    private function envValue(string $key): ?string
    {
        $value = $_SERVER[$key] ?? $_ENV[$key] ?? getenv($key);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
