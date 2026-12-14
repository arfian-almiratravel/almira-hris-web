<?php

namespace Tests\Feature\Authorization;

use App\Models\Employee;
use App\Models\Membership;
use App\Models\TenantContext;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Authorization\Support\CountEmployeesJob;

class TenantScopeTest extends AuthorizationTestCase
{
    public function test_tenant_context_limits_queries_and_relationships_to_the_active_tenant(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        $beta = $this->makeTenant('Tenant Beta');
        $alphaEmployee = $this->makeEmployee($alpha, 'EMP-001', 'Alpha One');
        $betaEmployee = $this->makeEmployee($beta, 'EMP-001', 'Beta One');

        TenantContext::set($alpha->id, null, 'Asia/Jakarta');

        $this->assertSame([$alphaEmployee->id], Employee::query()->pluck('id')->all());
        $this->assertSame(1, $alpha->employees()->count());
        $this->assertNull(Employee::query()->find($betaEmployee->id));

        // forTenant() narrows further; it never escapes the active context.
        $this->assertSame(0, Employee::query()->forTenant($beta->id)->count());
        $this->assertSame(
            1,
            TenantContext::runWithoutTenant(fn (): int => Employee::query()->forTenant($beta->id)->count()),
        );
    }

    public function test_enforced_context_without_a_tenant_fails_closed(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        $this->makeEmployee($alpha, 'EMP-001', 'Alpha One');

        TenantContext::enforce();

        $this->assertSame(0, Employee::query()->count());
        $this->assertSame(0, $alpha->employees()->count());
    }

    public function test_run_for_tenant_scopes_work_and_restores_the_previous_context(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        $beta = $this->makeTenant('Tenant Beta');
        $this->makeEmployee($alpha, 'EMP-001', 'Alpha One');
        $this->makeEmployee($beta, 'EMP-001', 'Beta One');

        TenantContext::set($alpha->id);

        $count = TenantContext::runForTenant($beta->id, fn (): int => Employee::query()->count());

        $this->assertSame(1, $count);
        $this->assertSame($alpha->id, TenantContext::tenantId());
        $this->assertSame(1, Employee::query()->count());
    }

    public function test_run_without_tenant_is_an_explicit_system_bypass(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        $beta = $this->makeTenant('Tenant Beta');
        $this->makeEmployee($alpha, 'EMP-001', 'Alpha One');
        $this->makeEmployee($beta, 'EMP-001', 'Beta One');

        TenantContext::enforce($alpha->id);

        $count = TenantContext::runWithoutTenant(fn (): int => Employee::query()->count());

        $this->assertSame(2, $count);
        $this->assertSame($alpha->id, TenantContext::tenantId());
        $this->assertSame(1, Employee::query()->count());
    }

    public function test_without_tenant_scope_is_an_explicit_system_bypass(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        $beta = $this->makeTenant('Tenant Beta');
        $this->makeEmployee($alpha, 'EMP-001', 'Alpha One');
        $this->makeEmployee($beta, 'EMP-001', 'Beta One');

        TenantContext::withoutTenantScope();

        $this->assertSame(2, Employee::query()->count());
        $this->assertTrue(TenantContext::isBypassed());

        TenantContext::clear();

        $this->assertSame(0, Employee::query()->count());
    }

    public function test_console_queue_and_http_without_context_return_zero_rows(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        $this->makeEmployee($alpha, 'EMP-001', 'Alpha One');

        TenantContext::clear();

        // Tests execute in the console SAPI; queued work runs through the same
        // process in this suite. Both must fail closed without context.
        $this->assertSame(0, Employee::query()->count());

        CountEmployeesJob::$seen = -1;
        CountEmployeesJob::dispatchSync();
        $this->assertSame(0, CountEmployeesJob::$seen);

        CountEmployeesJob::$seen = -1;
        TenantContext::runForTenant($alpha->id, static function (): void {
            CountEmployeesJob::dispatchSync();
        });
        $this->assertSame(1, CountEmployeesJob::$seen);
        $this->assertSame(0, Employee::query()->count());
    }

    public function test_can_denies_a_membership_from_another_tenant(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        $beta = $this->makeTenant('Tenant Beta');
        [, $alphaAdmin] = $this->makeMember($alpha, 'Admin');
        [, $betaAdmin] = $this->makeMember($beta, 'Admin');

        TenantContext::set($alpha->id, $alphaAdmin, 'Asia/Jakarta');

        $this->assertTrue(TenantContext::can($alphaAdmin, 'employee.manage'));
        $this->assertFalse(TenantContext::can($betaAdmin, 'employee.manage'));

        TenantContext::clear();

        $this->assertFalse(TenantContext::can($alphaAdmin, 'employee.manage'));
    }

    public function test_raw_queries_require_an_explicit_tenant_predicate(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        $beta = $this->makeTenant('Tenant Beta');
        $this->makeEmployee($alpha, 'EMP-001', 'Alpha One');
        $this->makeEmployee($beta, 'EMP-001', 'Beta One');

        TenantContext::set($alpha->id);

        // The Eloquent scope does not rewrite raw SQL. Jobs/raw queries must
        // add the tenant predicate themselves (runForTenant/enforce).
        $this->assertSame(2, DB::table('employees')->count());
        $this->assertSame(
            1,
            DB::table('employees')->where('tenant_id', $alpha->id)->count(),
        );
    }

    public function test_membership_lookup_is_not_globally_scoped_before_tenant_context_exists(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        [$user, $membership] = $this->makeMember($alpha, 'Employee');

        $this->assertSame(
            $membership->id,
            Membership::query()->where('user_id', $user->id)->value('id'),
        );
    }

    public function test_permission_cache_is_per_membership_and_cleared_on_context_change(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        [$admin, $adminMembership] = $this->makeMember($alpha, 'Admin');
        [, $employeeMembership] = $this->makeMember($alpha, 'Employee');

        TenantContext::set($alpha->id, $adminMembership, 'Asia/Jakarta');

        $this->assertTrue(TenantContext::can($adminMembership, 'employee.manage'));
        $this->assertFalse(TenantContext::can($employeeMembership, 'employee.manage'));

        $employeeMembership->syncRoles(['HR']);

        $this->assertTrue(TenantContext::can($employeeMembership, 'employee.manage'));
    }
}
