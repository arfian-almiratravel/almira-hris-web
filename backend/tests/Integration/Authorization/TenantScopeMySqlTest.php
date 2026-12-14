<?php

namespace Tests\Integration\Authorization;

use App\Models\Employee;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class TenantScopeMySqlTest extends AuthorizationMySqlTestCase
{
    public function test_mysql_tenant_scope_and_fail_closed_without_context(): void
    {
        $alpha = Tenant::factory()->create(['name' => 'Tenant Alpha']);
        $beta = Tenant::factory()->create(['name' => 'Tenant Beta']);

        $alphaEmployee = $this->employee($alpha, 'EMP-001', 'Alpha One');
        $betaEmployee = $this->employee($beta, 'EMP-001', 'Beta One');

        TenantContext::enforce($alpha->id);

        $this->assertSame([$alphaEmployee->id], Employee::query()->pluck('id')->all());
        $this->assertNull(Employee::query()->find($betaEmployee->id));

        TenantContext::enforce();

        $this->assertSame(0, Employee::query()->count());

        // Default (no context, no bypass) is also fail-closed on MySQL.
        TenantContext::clear();

        $this->assertSame(0, Employee::query()->count());
    }

    public function test_raw_queries_must_add_the_tenant_predicate_explicitly(): void
    {
        $alpha = Tenant::factory()->create(['name' => 'Tenant Alpha']);
        $beta = Tenant::factory()->create(['name' => 'Tenant Beta']);
        $this->employee($alpha, 'EMP-001', 'Alpha One');
        $this->employee($beta, 'EMP-001', 'Beta One');

        TenantContext::enforce($alpha->id);

        $this->assertSame(2, DB::table('employees')->count());
        $this->assertSame(1, DB::table('employees')->where('tenant_id', $alpha->id)->count());
    }

    public function test_run_for_tenant_restores_context_even_when_the_job_throws(): void
    {
        $alpha = Tenant::factory()->create(['name' => 'Tenant Alpha']);
        $beta = Tenant::factory()->create(['name' => 'Tenant Beta']);
        $this->employee($alpha, 'EMP-001', 'Alpha One');
        $this->employee($beta, 'EMP-001', 'Beta One');

        TenantContext::enforce($alpha->id);

        try {
            TenantContext::runForTenant($beta->id, function (): void {
                $this->assertSame(1, Employee::query()->count());

                throw new RuntimeException('synthetic job failure');
            });
        } catch (RuntimeException) {
            // expected
        }

        $this->assertSame($alpha->id, TenantContext::tenantId());
        $this->assertSame(1, Employee::query()->count());
    }

    public function test_membership_identity_lookup_works_before_tenant_context(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->create();
        $membership = Membership::factory()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);

        $this->assertSame(
            $membership->id,
            Membership::query()->where('user_id', $user->id)->value('id'),
        );
    }

    public function test_permission_cache_is_membership_scoped_and_cleared_on_role_change(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->create();
        $membership = Membership::factory()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);
        $membership->syncRoles(['Employee']);

        TenantContext::set($tenant->id, $membership);

        $this->assertFalse(TenantContext::can($membership, 'employee.manage'));

        $membership->syncRoles(['HR']);

        $this->assertTrue(TenantContext::can($membership, 'employee.manage'));
    }

    public function test_cross_tenant_relationship_query_is_empty(): void
    {
        $alpha = Tenant::factory()->create(['name' => 'Tenant Alpha']);
        $beta = Tenant::factory()->create(['name' => 'Tenant Beta']);
        $this->employee($beta, 'EMP-001', 'Beta One');

        TenantContext::enforce($alpha->id);

        $this->assertCount(0, $alpha->employees);
        $this->assertSame(0, Employee::query()->forTenant($beta->id)->count());
    }

    private function employee(Tenant $tenant, string $number, string $name): Employee
    {
        return Employee::factory()->create([
            'tenant_id' => $tenant->id,
            'employee_number' => $number,
            'full_name' => $name,
            'status' => 'active',
            'version' => 1,
        ]);
    }
}
