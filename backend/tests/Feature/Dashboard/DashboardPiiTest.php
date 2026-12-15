<?php

namespace Tests\Feature\Dashboard;

use App\Models\AttendanceEvent;
use Illuminate\Support\Facades\DB;

class DashboardPiiTest extends DashboardTestCase
{
    public function test_dashboard_renders_no_private_employee_fields(): void
    {
        $tenant = $this->makeTenant('Tenant PII');
        $employee = $this->makeEmployee($tenant, 'EMP-PII1', 'Karyawan Pribadi');
        $this->makePrivateProfile($tenant, $employee);

        $shift = $this->makeShift($tenant);
        $this->assignSchedule($tenant, $employee, $shift, $this->todayDate());
        // Late clock-in makes the row an exception so the employee name renders.
        $this->makeEvent($tenant, $employee, AttendanceEvent::TYPE_CLOCK_IN, $this->todayDate().' 09:30:00');

        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->loginAs($hrUser, $hrMembership, $tenant);
        $response = $this->get('/app');

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $response->assertOk()
            ->assertSee('Karyawan Pribadi')
            ->assertDontSee('NIK-DASHBOARD-SECRET')
            ->assertDontSee('NPWP-DASHBOARD-SECRET')
            ->assertDontSee('ALAMAT-DASHBOARD-SECRET')
            ->assertDontSee('TEMPAT-DASHBOARD-SECRET')
            ->assertDontSee('0800-DASHBOARD-SECRET')
            ->assertDontSee('secret-dashboard@example.invalid')
            ->assertDontSee('salary', false)
            ->assertDontSee('NIK', false)
            ->assertDontSee('NPWP', false);

        foreach ($queries as $entry) {
            $sql = strtolower((string) ($entry['query'] ?? ''));
            $this->assertStringNotContainsString('employee_private', $sql, 'Dashboard must not query employee_private.');
        }
    }

    public function test_employee_self_dashboard_has_no_private_fields(): void
    {
        $tenant = $this->makeTenant('Tenant PII Self');
        $employee = $this->makeEmployee($tenant, 'EMP-PII2', 'Diri Pribadi');
        $this->makePrivateProfile($tenant, $employee);

        [$user, $membership] = $this->makeMember($tenant, 'Employee', $employee);

        $this->loginAs($user, $membership, $tenant);
        $response = $this->get('/app');

        $response->assertOk()
            ->assertSee('data-dashboard-scope="self"', false)
            ->assertDontSee('NIK-DASHBOARD-SECRET')
            ->assertDontSee('NPWP-DASHBOARD-SECRET')
            ->assertDontSee('ALAMAT-DASHBOARD-SECRET')
            ->assertDontSee('secret-dashboard@example.invalid');
    }
}
