<?php

namespace Tests\Feature\Reports;

use App\Models\LeaveRequest;
use App\Models\Membership;
use App\Models\TenantContext;
use App\Services\Reports\ReportQueryService;
use Carbon\CarbonImmutable;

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

    public function test_attendance_pagination_is_stable_across_employee_chunks(): void
    {
        $tenant = $this->makeTenant('Tenant Alpha');
        [$user, $membership] = $this->makeMember($tenant, 'HR');

        $shift = $this->makeShift($tenant);
        $date = $this->reportDate();

        for ($i = 0; $i < 120; $i++) {
            $employee = $this->makeEmployee($tenant, sprintf('EMP-CHUNK-%03d', $i), sprintf('Karyawan Chunk %03d', $i));
            $this->assignSchedule($tenant, $employee, $shift, $date);
        }

        $this->loginAs($user, $membership, $tenant);

        $filters = [
            'date_from' => $date,
            'date_to' => $date,
            'sort' => 'employee_name',
            'direction' => 'asc',
            'per_page' => 100,
        ];

        // Employee chunk size is 100, so page 1 (1–100) and page 2 (101–120)
        // cross the chunk boundary; order and totals must stay identical to a
        // single in-memory sort.
        $this->get(route('reports.attendance', $filters))
            ->assertOk()
            ->assertSee('Karyawan Chunk 000')
            ->assertSee('Karyawan Chunk 099')
            ->assertDontSee('Karyawan Chunk 100')
            ->assertSee('120')
            ->assertDontSee('data-t15-page-capped', false);

        $this->get(route('reports.attendance', array_merge($filters, ['page' => 2])))
            ->assertOk()
            ->assertDontSee('Karyawan Chunk 000')
            ->assertSee('Karyawan Chunk 100')
            ->assertSee('Karyawan Chunk 119');

        // Deep page: bound the merge window (100 rows here) so page 9999 cannot
        // materialise all 120 rows; it is clamped to the last allowed page and
        // must show an explicit cap notice rather than implying full pagination.
        config(['reports.attendance_max_page_rows' => 100]);

        $this->get(route('reports.attendance', array_merge($filters, ['page' => 9999])))
            ->assertOk()
            ->assertSee('Karyawan Chunk 000')
            ->assertDontSee('Karyawan Chunk 100')
            ->assertSee('data-t15-page-capped', false)
            ->assertSee('Hanya 100 baris pertama');
    }

    public function test_attendance_status_and_date_sorts_are_consistent_across_chunks(): void
    {
        $tenant = $this->makeTenant('Tenant Alpha');
        [$user, $membership] = $this->makeMember($tenant, 'HR');

        $shift = $this->makeShift($tenant);
        $date = $this->reportDate();
        $nextDate = CarbonImmutable::parse($date)->addDay()->toDateString();

        for ($i = 0; $i < 110; $i++) {
            $employee = $this->makeEmployee($tenant, sprintf('EMP-MIX-%03d', $i), sprintf('Karyawan Mix %03d', $i));
            $workDate = $i % 2 === 0 ? $date : $nextDate;
            $this->assignSchedule($tenant, $employee, $shift, $workDate);

            if ($i % 2 === 0) {
                $this->makeEvent($tenant, $employee, 'clock_in', $workDate.' 00:55:00', $workDate);
                $this->makeEvent($tenant, $employee, 'clock_out', $workDate.' 09:00:00', $workDate);
            }
        }

        $this->loginAs($user, $membership, $tenant);

        $base = [
            'date_from' => $date,
            'date_to' => $nextDate,
            'per_page' => 100,
        ];

        $statusPage = $this->attendancePage($membership, array_merge($base, [
            'sort' => 'status',
            'direction' => 'asc',
        ]));

        // 55 absent rows sort before 55 on-time rows; page 1 is capped at 100.
        $this->assertCount(100, $statusPage['table']['rows']);
        $this->assertSame(110, $statusPage['table']['pagination']['total']);
        $this->assertSame(2, $statusPage['table']['pagination']['pages']);
        $this->assertSame('Tidak hadir', $statusPage['table']['rows'][0]['cells']['status']['badge']['label']);

        $statusPage2 = $this->attendancePage($membership, array_merge($base, [
            'sort' => 'status',
            'direction' => 'asc',
            'page' => 2,
        ]));

        $this->assertCount(10, $statusPage2['table']['rows']);

        foreach ($statusPage2['table']['rows'] as $row) {
            $this->assertSame('Tepat waktu', $row['cells']['status']['badge']['label']);
        }

        // work_date asc: 55 rows on the first date then 55 on the next date.
        // Page 2 (rows 101–110) must all be from the later date.
        $datePage2 = $this->attendancePage($membership, array_merge($base, [
            'sort' => 'work_date',
            'direction' => 'asc',
            'page' => 2,
        ]));

        $expectedDate = CarbonImmutable::parse($nextDate)->format('d-m-Y');

        $this->assertCount(10, $datePage2['table']['rows']);

        foreach ($datePage2['table']['rows'] as $row) {
            $this->assertSame($expectedDate, $row['cells']['work_date']['text']);
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function attendancePage(Membership $membership, array $filters): array
    {
        return TenantContext::runForTenant(
            $membership->tenant_id,
            fn (): array => app(ReportQueryService::class)->attendance($filters, $membership),
            $membership,
            'Asia/Jakarta',
        );
    }
}
