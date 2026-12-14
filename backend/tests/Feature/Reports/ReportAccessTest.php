<?php

namespace Tests\Feature\Reports;

use App\Models\LeaveRequest;

class ReportAccessTest extends ReportsTestCase
{
    public function test_attendance_report_is_role_and_tenant_scoped_and_masks_private_fields(): void
    {
        $tenant = $this->makeTenant('Tenant Alpha');

        $managerEmployee = $this->makeEmployee($tenant, 'EMP-001', 'Budi Manager');
        $directEmployee = $this->makeEmployee($tenant, 'EMP-002', 'Ayu Direct');
        $otherEmployee = $this->makeEmployee($tenant, 'EMP-003', 'Rina Other');

        $this->assignManager($tenant, $directEmployee, $managerEmployee);
        $this->assignManager($tenant, $otherEmployee, $this->makeEmployee($tenant, 'EMP-004', 'Other Manager'));

        [$managerUser, $managerMembership] = $this->makeMember($tenant, 'Manager', $managerEmployee);

        [$directUser, $directMembership] = $this->makeMember($tenant, 'Employee', $directEmployee);
        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');

        $shift = $this->makeShift($tenant);
        $date = $this->reportDate();

        foreach ([$managerEmployee, $directEmployee, $otherEmployee] as $employee) {
            $this->assignSchedule($tenant, $employee, $shift, $date);
        }

        $this->makeEvent($tenant, $directEmployee, 'clock_in', $date.' 00:55:00', $date);
        $this->makeEvent($tenant, $directEmployee, 'clock_out', $date.' 09:00:00', $date);

        $this->loginAs($directUser, $directMembership, $tenant);
        $this->get(route('reports.attendance', $this->monthQuery()))
            ->assertOk()
            ->assertSee('Ayu Direct')
            ->assertDontSee('Budi Manager')
            ->assertDontSee('Rina Other')
            ->assertSee('Data Anda sendiri')
            ->assertDontSee('NIK', false)
            ->assertDontSee('NPWP', false)
            ->assertDontSee('salary', false);

        $this->loginAs($managerUser, $managerMembership, $tenant);
        $this->get(route('reports.attendance', $this->monthQuery()))
            ->assertOk()
            ->assertSee('Budi Manager')
            ->assertSee('Ayu Direct')
            ->assertDontSee('Rina Other')
            ->assertSee('Tim langsung + diri sendiri');

        $this->loginAs($hrUser, $hrMembership, $tenant);
        $this->get(route('reports.attendance', $this->monthQuery()))
            ->assertOk()
            ->assertSee('Rina Other')
            ->assertSee('Seluruh tenant');

        [$auditor, $auditorMembership] = $this->makeMember($tenant, 'Auditor');
        $this->loginAs($auditor, $auditorMembership, $tenant);
        $this->get(route('reports.attendance', $this->monthQuery()))->assertForbidden();
    }

    public function test_attendance_query_requires_a_valid_bounded_date_range(): void
    {
        $tenant = $this->makeTenant('Tenant Alpha');
        [$user, $membership] = $this->makeMember($tenant, 'HR');
        $this->loginAs($user, $membership, $tenant);

        $this->get(route('reports.attendance'))->assertStatus(422);

        $this->get(route('reports.attendance', [
            'date_from' => '2026-01-01',
            'date_to' => '2027-01-02',
        ]))->assertStatus(422);

        $this->get(route('reports.attendance', [
            'date_from' => '2026-01-01',
            'date_to' => '2026-12-31',
            'sort' => 'salary',
        ]))->assertStatus(422);
    }

    public function test_leave_report_is_scoped_and_never_exposes_reason_or_attachment_content(): void
    {
        $tenant = $this->makeTenant('Tenant Alpha');

        $managerEmployee = $this->makeEmployee($tenant, 'EMP-001', 'Budi Manager');
        $directEmployee = $this->makeEmployee($tenant, 'EMP-002', 'Ayu Direct');
        $otherEmployee = $this->makeEmployee($tenant, 'EMP-003', 'Rina Other');

        $this->assignManager($tenant, $directEmployee, $managerEmployee);

        [$managerUser, $managerMembership] = $this->makeMember($tenant, 'Manager', $managerEmployee);

        [$directUser, $directMembership] = $this->makeMember($tenant, 'Employee', $directEmployee);
        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');

        $policy = $this->makePolicy($tenant);

        foreach ([$directEmployee, $otherEmployee] as $employee) {
            $account = $this->makeAccount($tenant, $employee, $policy);
            $requester = $employee === $directEmployee ? $directMembership : $hrMembership;

            $this->makeRequest(
                $tenant,
                $employee,
                $policy,
                $account,
                $requester,
                $requester,
                [
                    'start_date' => '2026-06-10',
                    'end_date' => '2026-06-12',
                    'quantity' => '3.00',
                    'status' => LeaveRequest::STATUS_APPROVED,
                    'reason' => 'Rahasia medis sintetis JANGAN-TAMPIL.',
                ],
            );
        }

        $this->loginAs($directUser, $directMembership, $tenant);
        $this->get(route('reports.leave', ['year' => '2026']))
            ->assertOk()
            ->assertSee('Ayu Direct')
            ->assertDontSee('Rina Other')
            ->assertDontSee('JANGAN-TAMPIL')
            ->assertDontSee('Lampiran')
            ->assertSee('Data Anda sendiri');

        $this->loginAs($managerUser, $managerMembership, $tenant);
        $this->get(route('reports.leave', ['year' => '2026']))
            ->assertOk()
            ->assertSee('Ayu Direct')
            ->assertDontSee('Rina Other');

        $this->loginAs($hrUser, $hrMembership, $tenant);
        $this->get(route('reports.leave', ['year' => '2026']))
            ->assertOk()
            ->assertSee('Rina Other')
            ->assertDontSee('JANGAN-TAMPIL');
    }

    public function test_hub_and_jobs_cards_follow_role_matrix(): void
    {
        $tenant = $this->makeTenant('Tenant Alpha');
        [$employee, $employeeMembership] = $this->makeMember($tenant, 'Employee');

        $this->loginAs($employee, $employeeMembership, $tenant);
        $this->get(route('reports.index'))
            ->assertOk()
            ->assertSee('data-report-card="attendance"', false)
            ->assertSee('data-report-card="jobs"', false)
            ->assertSee('data-report-card-can="false"', false);

        [$auditor, $auditorMembership] = $this->makeMember($tenant, 'Auditor');
        $this->loginAs($auditor, $auditorMembership, $tenant);
        $this->get(route('reports.index'))
            ->assertOk()
            ->assertSee('data-report-card="jobs"', false)
            ->assertSee('data-report-card-can="true"', false);

        $this->get(route('reports.jobs'))->assertOk()->assertSee('Belum ada job export');
    }
}
