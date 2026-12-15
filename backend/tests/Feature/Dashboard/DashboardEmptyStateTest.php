<?php

namespace Tests\Feature\Dashboard;

class DashboardEmptyStateTest extends DashboardTestCase
{
    public function test_new_tenant_shows_onboarding_instead_of_contextless_zero(): void
    {
        $tenant = $this->makeTenant('Tenant Baru');
        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');

        $this->loginAs($hrUser, $hrMembership, $tenant);
        $response = $this->get('/app');

        $response->assertOk()
            ->assertSee('data-dashboard-onboarding', false)
            ->assertSee('Mulai dengan data organisasi')
            ->assertSee('Tambah karyawan')
            ->assertDontSee('data-kpi="active-employees"', false)
            ->assertDontSee('data-kpi="present-today"', false);
    }

    public function test_empty_sections_render_explicit_empty_messages(): void
    {
        $tenant = $this->makeTenant('Tenant Tenang');
        $employee = $this->makeEmployee($tenant, 'EMP-E01', 'Karyawan Tenang');
        $this->makeMember($tenant, 'Employee', $employee);

        $policy = $this->makePolicy($tenant);
        $this->makeAccount($tenant, $employee, $policy);

        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');

        $this->loginAs($hrUser, $hrMembership, $tenant);
        $response = $this->get('/app');

        $response->assertOk()
            ->assertDontSee('data-dashboard-onboarding', false)
            ->assertSee('data-dashboard-actions', false)
            ->assertSee('Tidak ada tindakan mendesak.')
            ->assertSee('data-dashboard-today', false)
            ->assertSee('Tidak ada exception kehadiran hari ini.')
            ->assertSee('data-dashboard-upcoming-leave', false)
            ->assertSee('Tidak ada cuti terjadwal dalam 7 hari.');
    }
}
