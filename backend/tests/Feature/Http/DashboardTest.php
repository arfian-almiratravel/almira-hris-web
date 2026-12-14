<?php

namespace Tests\Feature\Http;

use Illuminate\Support\Facades\DB;

class DashboardTest extends HttpTestCase
{
    public function test_authenticated_member_sees_trusted_tenant_and_user_context(): void
    {
        $tenant = $this->makeTenant('Tenant Dashboard');
        [$user, $membership] = $this->makeMember($tenant);

        $response = $this->actingAs($user)
            ->withSession($this->sessionContext($tenant, $membership, 'Employee'))
            ->get('/app');

        $response->assertOk();
        $response->assertSee('data-dashboard', false);
        $response->assertSee('Beranda');
        $response->assertSee('Tenant Dashboard');
        $response->assertSee($user->name);
        $response->assertSee('Employee');
        $response->assertSee('data-auth-user-menu', false);
        $response->assertSee('action="'.route('logout').'"', false);
    }

    public function test_dashboard_redirects_when_the_session_tenant_context_is_missing(): void
    {
        $tenant = $this->makeTenant();
        [$user] = $this->makeMember($tenant);

        // Authenticated but with no trusted membership/tenant session keys.
        $this->actingAs($user)->get('/app')->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_dashboard_does_not_query_any_domain_table(): void
    {
        $tenant = $this->makeTenant('Tenant Query Log');
        [$user, $membership] = $this->makeMember($tenant);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($user)
            ->withSession($this->sessionContext($tenant, $membership))
            ->get('/app')
            ->assertOk();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // Identity/membership lookups are expected; domain tables are not.
        $this->assertNotEmpty($queries);

        $domainTables = [
            'employees',
            'employment_assignments',
            'attendance_events',
            'leave_requests',
            'leave_ledger',
            'approval_instances',
            'notifications',
            'report_exports',
        ];

        foreach ($queries as $entry) {
            $sql = strtolower((string) ($entry['query'] ?? ''));

            foreach ($domainTables as $table) {
                $this->assertStringNotContainsString(
                    $table,
                    $sql,
                    "Dashboard must not query domain table [{$table}]: {$sql}",
                );
            }
        }
    }

    public function test_dashboard_view_source_contains_no_database_access(): void
    {
        $source = (string) file_get_contents(resource_path('views/dashboard.blade.php'));

        foreach (['DB::', '::query(', '->where(', '->get()', 'Model::'] as $needle) {
            $this->assertStringNotContainsString($needle, $source, "Dashboard view must not contain [{$needle}].");
        }
    }
}
