<?php

namespace Tests\Feature\Authorization;

use App\Models\Employee;
use App\Models\Tenant;
use App\Models\TenantContext;
use Illuminate\Support\Facades\Route;

class TenantContextMiddlewareTest extends AuthorizationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['web', 'auth', 'membership.active', 'tenant.context'])
            ->get('/_test/tenant-context', function (): array {
                return [
                    'tenant_id' => TenantContext::tenantId(),
                    'membership_id' => TenantContext::membershipId(),
                    'employee_count' => Employee::query()->count(),
                ];
            });

        Route::middleware(['web', 'auth', 'tenant.context'])
            ->get('/_test/tenant-context-only', fn (): array => [
                'tenant_id' => TenantContext::tenantId(),
            ]);

        // Deliberately no tenant context middleware: the model scope itself
        // must fail closed for an HTTP request.
        Route::middleware(['web'])->get(
            '/_test/no-tenant-domain-count',
            fn (): array => ['employee_count' => Employee::query()->count()],
        );
    }

    public function test_context_comes_from_the_active_membership_not_request_input(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        $beta = $this->makeTenant('Tenant Beta');
        $this->makeEmployee($alpha, 'EMP-001', 'Alpha One');
        $betaEmployee = $this->makeEmployee($beta, 'EMP-001', 'Beta One');

        [$user, $membership] = $this->makeMember($alpha, 'Employee');

        $response = $this->actingAs($user)
            ->withSession([
                'auth.tenant_id' => $alpha->id,
                'auth.membership_id' => $membership->id,
            ])
            ->get('/_test/tenant-context?tenant_id='.$beta->id);

        $response->assertOk();
        $response->assertJson([
            'tenant_id' => $alpha->id,
            'membership_id' => $membership->id,
            'employee_count' => 1,
        ]);

        $this->assertStringNotContainsString($betaEmployee->id, $response->getContent());

        // The in-process context must not survive the response.
        $this->assertNull(TenantContext::tenantId());
    }

    public function test_http_route_without_tenant_context_gets_zero_rows(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        $this->makeEmployee($alpha, 'EMP-001', 'Alpha One');

        TenantContext::clear();

        $this->get('/_test/no-tenant-domain-count')
            ->assertOk()
            ->assertJson(['employee_count' => 0]);
    }

    public function test_missing_session_context_fails_closed_with_404(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        [$user] = $this->makeMember($alpha, 'Employee');

        $this->actingAs($user)
            ->get('/_test/tenant-context-only')
            ->assertNotFound();
    }

    public function test_session_membership_must_match_the_tenant_and_user(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        $beta = $this->makeTenant('Tenant Beta');
        [$user, $membership] = $this->makeMember($alpha, 'Employee');

        $this->actingAs($user)
            ->withSession([
                'auth.tenant_id' => $beta->id,
                'auth.membership_id' => $membership->id,
            ])
            ->get('/_test/tenant-context-only')
            ->assertNotFound();
    }

    public function test_suspended_tenant_context_is_rejected(): void
    {
        $tenant = Tenant::factory()->create([
            'name' => 'Tenant Suspended',
            'status' => 'suspended',
        ]);
        [$user, $membership] = $this->makeMember($tenant, 'Employee');

        $this->actingAs($user)
            ->withSession([
                'auth.tenant_id' => $tenant->id,
                'auth.membership_id' => $membership->id,
            ])
            ->get('/_test/tenant-context-only')
            ->assertNotFound();
    }

    public function test_inactive_membership_is_rejected_before_context_is_established(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha');
        [$user, $membership] = $this->makeMember($alpha, 'Employee', null, 'inactive');

        $this->actingAs($user)
            ->withSession([
                'auth.tenant_id' => $alpha->id,
                'auth.membership_id' => $membership->id,
            ])
            ->get('/_test/tenant-context')
            ->assertRedirect(route('login'));
    }
}
