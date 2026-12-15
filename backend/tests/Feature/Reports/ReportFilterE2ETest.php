<?php

namespace Tests\Feature\Reports;

use App\Models\LeaveRequest;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;

/**
 * T15 integration: empty/filled reports, date/branch/status filters, ordering
 * and pagination on the production routes with real database rows.
 */
class ReportFilterE2ETest extends ReportsTestCase
{
    public function test_attendance_report_empty_filled_and_filters_by_date_branch_and_status(): void
    {
        $tenant = $this->makeTenant('Tenant Filter Attendance');
        [$user, $membership] = $this->makeMember($tenant, 'HR');

        $orgA = $this->makeOrgUnit($tenant, 'Unit Operasi');
        $orgB = $this->makeOrgUnit($tenant, 'Unit Keuangan');

        $onTime = $this->makeEmployee($tenant, 'EMP-FLT-1', 'Ayu Tepat');
        $absent = $this->makeEmployee($tenant, 'EMP-FLT-2', 'Budi Absen');
        $late = $this->makeEmployee($tenant, 'EMP-FLT-3', 'Citra Terlambat');
        $nextDay = $this->makeEmployee($tenant, 'EMP-FLT-4', 'Dedi Hari Lain');

        $this->assignToOrgUnit($tenant, $onTime, $orgA);
        $this->assignToOrgUnit($tenant, $absent, $orgB);
        $this->assignToOrgUnit($tenant, $late, $orgA);
        $this->assignToOrgUnit($tenant, $nextDay, $orgA);

        $shift = $this->makeShift($tenant);
        $date = $this->reportDate();
        $following = CarbonImmutable::parse($date)->addDay()->toDateString();

        $this->assignSchedule($tenant, $onTime, $shift, $date);
        $this->assignSchedule($tenant, $absent, $shift, $date);
        $this->assignSchedule($tenant, $late, $shift, $date);
        $this->assignSchedule($tenant, $nextDay, $shift, $following);

        // 07:55 / 16:00 WIB -> on_time; 09:00 WIB -> late.
        $this->makeEvent($tenant, $onTime, 'clock_in', $date.' 00:55:00', $date);
        $this->makeEvent($tenant, $onTime, 'clock_out', $date.' 09:00:00', $date);
        $this->makeEvent($tenant, $late, 'clock_in', $date.' 02:00:00', $date);
        $this->makeEvent($tenant, $late, 'clock_out', $date.' 09:00:00', $date);
        $this->makeEvent($tenant, $nextDay, 'clock_in', $following.' 00:55:00', $following);
        $this->makeEvent($tenant, $nextDay, 'clock_out', $following.' 09:00:00', $following);

        $this->loginAs($user, $membership, $tenant);

        // Empty period: explicit empty state, no rows.
        $empty = $this->get(route('reports.attendance', [
            'date_from' => '2020-01-01',
            'date_to' => '2020-01-31',
        ]))->assertOk()
            ->assertSee('Belum ada data absensi')
            ->assertDontSee('data-filtered-empty', false);

        $this->assertSame([], $empty->viewData('table')['rows']);
        $this->assertSame(0, $empty->viewData('summary')['total']);

        // Filled period: only rows inside the selected dates.
        $filled = $this->get(route('reports.attendance', [
            'date_from' => $date,
            'date_to' => $date,
        ]))->assertOk()
            ->assertSee('Ayu Tepat')
            ->assertSee('Budi Absen')
            ->assertSee('Citra Terlambat')
            ->assertDontSee('Dedi Hari Lain');

        $this->assertSame(3, $filled->viewData('summary')['total']);
        $this->assertSame(3, $filled->viewData('table')['pagination']['total']);

        // Date filter: next day only.
        $byDate = $this->get(route('reports.attendance', [
            'date_from' => $following,
            'date_to' => $following,
        ]))->assertOk()
            ->assertSee('Dedi Hari Lain')
            ->assertDontSee('Ayu Tepat');

        $this->assertCount(1, $byDate->viewData('table')['rows']);

        // Branch (org unit) filter.
        $byBranch = $this->get(route('reports.attendance', [
            'date_from' => $date,
            'date_to' => $date,
            'org_unit_id' => $orgA->id,
        ]))->assertOk()
            ->assertSee('Ayu Tepat')
            ->assertSee('Citra Terlambat')
            ->assertDontSee('Budi Absen');

        $this->assertSame(2, $byBranch->viewData('summary')['total']);

        // Status filters.
        $byLate = $this->get(route('reports.attendance', [
            'date_from' => $date,
            'date_to' => $date,
            'status' => 'late',
        ]))->assertOk()
            ->assertSee('Citra Terlambat')
            ->assertDontSee('Ayu Tepat')
            ->assertDontSee('Budi Absen');

        $this->assertSame(['Citra Terlambat'], $this->rowNames($byLate));

        $byAbsent = $this->get(route('reports.attendance', [
            'date_from' => $date,
            'date_to' => $date,
            'status' => 'absent',
        ]))->assertOk();

        $this->assertSame(['Budi Absen'], $this->rowNames($byAbsent));

        $byOnTime = $this->get(route('reports.attendance', [
            'date_from' => $date,
            'date_to' => $date,
            'status' => 'on_time',
        ]))->assertOk();

        $this->assertSame(['Ayu Tepat'], $this->rowNames($byOnTime));

        // Filtered-empty state.
        $this->get(route('reports.attendance', [
            'date_from' => $following,
            'date_to' => $following,
            'status' => 'late',
        ]))->assertOk()
            ->assertSee('Tidak ada hasil')
            ->assertSee('data-filtered-empty', false)
            ->assertSee('data-filter-reset', false);
    }

    public function test_attendance_report_orders_rows_by_employee_name_and_work_date(): void
    {
        $tenant = $this->makeTenant('Tenant Sort Attendance');
        [$user, $membership] = $this->makeMember($tenant, 'HR');

        $shift = $this->makeShift($tenant);
        $firstDate = $this->reportDate();
        $secondDate = CarbonImmutable::parse($firstDate)->addDay()->toDateString();

        $zeta = $this->makeEmployee($tenant, 'EMP-SORT-1', 'Zeta Akhir');
        $alpha = $this->makeEmployee($tenant, 'EMP-SORT-2', 'Alpha Awal');
        $middle = $this->makeEmployee($tenant, 'EMP-SORT-3', 'Mila Tengah');

        $this->assignSchedule($tenant, $zeta, $shift, $firstDate);
        $this->assignSchedule($tenant, $alpha, $shift, $secondDate);
        $this->assignSchedule($tenant, $middle, $shift, $firstDate);

        $this->loginAs($user, $membership, $tenant);

        $base = ['date_from' => $firstDate, 'date_to' => $secondDate];

        $asc = $this->get(route('reports.attendance', array_merge($base, [
            'sort' => 'employee_name',
            'direction' => 'asc',
        ])))->assertOk();
        $this->assertSame(['Alpha Awal', 'Mila Tengah', 'Zeta Akhir'], $this->rowNames($asc));

        $desc = $this->get(route('reports.attendance', array_merge($base, [
            'sort' => 'employee_name',
            'direction' => 'desc',
        ])))->assertOk();
        $this->assertSame(['Zeta Akhir', 'Mila Tengah', 'Alpha Awal'], $this->rowNames($desc));

        $byDateAsc = $this->get(route('reports.attendance', array_merge($base, [
            'sort' => 'work_date',
            'direction' => 'asc',
        ])))->assertOk();
        $rows = $byDateAsc->viewData('table')['rows'];
        $this->assertCount(3, $rows);
        $this->assertStringContainsString(
            CarbonImmutable::parse($firstDate)->format('d-m-Y'),
            $rows[0]['cells']['work_date']['text'],
        );
        $this->assertStringContainsString(
            CarbonImmutable::parse($secondDate)->format('d-m-Y'),
            $rows[2]['cells']['work_date']['text'],
        );
    }

    public function test_leave_report_empty_filled_and_filters_by_policy_status_and_branch(): void
    {
        $tenant = $this->makeTenant('Tenant Filter Leave');
        [$user, $membership] = $this->makeMember($tenant, 'HR');

        $orgA = $this->makeOrgUnit($tenant, 'Unit Operasi');
        $orgB = $this->makeOrgUnit($tenant, 'Unit Keuangan');

        $ayu = $this->makeEmployee($tenant, 'EMP-LV-1', 'Ayu Alpha');
        $budi = $this->makeEmployee($tenant, 'EMP-LV-2', 'Budi Beta');

        $this->assignToOrgUnit($tenant, $ayu, $orgA);
        $this->assignToOrgUnit($tenant, $budi, $orgB);

        $annual = $this->makePolicy($tenant, ['code' => 'ANNUAL', 'name' => 'Cuti Tahunan']);
        $sick = $this->makePolicy($tenant, ['code' => 'SICK', 'name' => 'Cuti Sakit']);

        $ayuAnnual = $this->makeAccount($tenant, $ayu, $annual);
        $ayuSick = $this->makeAccount($tenant, $ayu, $sick, ['leave_policy_id' => $sick->id]);
        $budiSick = $this->makeAccount($tenant, $budi, $sick);

        $approvedAyu = $this->makeRequest($tenant, $ayu, $annual, $ayuAnnual, $membership, $membership, [
            'start_date' => '2026-03-10',
            'end_date' => '2026-03-11',
            'quantity' => '2.00',
            'status' => LeaveRequest::STATUS_APPROVED,
            'reason' => 'Rahasia satu JANGAN-TAMPIL.',
        ]);

        $approvedSickAyu = $this->makeRequest($tenant, $ayu, $sick, $ayuSick, $membership, $membership, [
            'start_date' => '2026-02-10',
            'end_date' => '2026-02-10',
            'quantity' => '1.00',
            'status' => LeaveRequest::STATUS_APPROVED,
            'reason' => 'Rahasia medis JANGAN-TAMPIL.',
        ]);

        $submittedBudi = $this->makeRequest($tenant, $budi, $sick, $budiSick, $membership, $membership, [
            'start_date' => '2026-04-10',
            'end_date' => '2026-04-10',
            'quantity' => '1.00',
            'status' => LeaveRequest::STATUS_SUBMITTED,
            'reason' => 'Rahasia Budi JANGAN-TAMPIL.',
        ]);

        $this->loginAs($user, $membership, $tenant);

        // Empty year.
        $empty = $this->get(route('reports.leave', ['year' => '2030']))
            ->assertOk()
            ->assertSee('Belum ada data cuti')
            ->assertDontSee('data-filtered-empty', false);

        $this->assertSame([], $empty->viewData('table')['rows']);
        $this->assertSame(0, $empty->viewData('summary')['requests']);

        // Filled year: rows present, reason never shown.
        $filled = $this->get(route('reports.leave', ['year' => '2026']))
            ->assertOk()
            ->assertSee('Ayu Alpha')
            ->assertSee('Budi Beta')
            ->assertDontSee('JANGAN-TAMPIL')
            ->assertDontSee('Lampiran');

        $this->assertSame(3, $filled->viewData('summary')['requests']);
        $this->assertSame(2, $filled->viewData('summary')['employees']);
        $this->assertSame(3, $filled->viewData('table')['pagination']['total']);

        // Status filter.
        $byStatus = $this->get(route('reports.leave', [
            'year' => '2026',
            'status' => 'approved',
        ]))->assertOk();

        $this->assertEqualsCanonicalizing(
            [$approvedAyu->id, $approvedSickAyu->id],
            $this->rowIds($byStatus),
        );

        // Policy filter.
        $byPolicy = $this->get(route('reports.leave', [
            'year' => '2026',
            'policy_id' => $sick->id,
        ]))->assertOk();

        $this->assertEqualsCanonicalizing(
            [$approvedSickAyu->id, $submittedBudi->id],
            $this->rowIds($byPolicy),
        );

        // Branch (org unit) filter.
        $byBranch = $this->get(route('reports.leave', [
            'year' => '2026',
            'org_unit_id' => $orgB->id,
        ]))->assertOk()
            ->assertSee('Budi Beta')
            ->assertDontSee('Ayu Alpha');

        $this->assertSame([$submittedBudi->id], $this->rowIds($byBranch));

        // Filtered-empty.
        $this->get(route('reports.leave', [
            'year' => '2026',
            'status' => 'rejected',
        ]))->assertOk()
            ->assertSee('Tidak ada hasil')
            ->assertSee('data-filtered-empty', false);

        // Ordering by start_date asc/desc and employee_name asc.
        $asc = $this->get(route('reports.leave', [
            'year' => '2026',
            'sort' => 'start_date',
            'direction' => 'asc',
        ]))->assertOk();
        $this->assertSame(
            [$approvedSickAyu->id, $approvedAyu->id, $submittedBudi->id],
            $this->rowIds($asc),
        );

        $desc = $this->get(route('reports.leave', [
            'year' => '2026',
            'sort' => 'start_date',
            'direction' => 'desc',
        ]))->assertOk();
        $this->assertSame(
            [$submittedBudi->id, $approvedAyu->id, $approvedSickAyu->id],
            $this->rowIds($desc),
        );

        $byName = $this->get(route('reports.leave', [
            'year' => '2026',
            'sort' => 'employee_name',
            'direction' => 'asc',
        ]))->assertOk();
        $names = array_map(
            static fn (array $row): string => (string) $row['cells']['employee']['text'],
            $byName->viewData('table')['rows'],
        );
        $this->assertSame(['Ayu Alpha', 'Ayu Alpha', 'Budi Beta'], $names);
        $this->assertNotSame([], $names);
    }

    public function test_leave_report_paginates_and_handles_invalid_query_parameters(): void
    {
        $tenant = $this->makeTenant('Tenant Paginate Leave');
        [$user, $membership] = $this->makeMember($tenant, 'HR');

        $employee = $this->makeEmployee($tenant, 'EMP-LV-PG', 'Karyawan Paginasi');
        $policy = $this->makePolicy($tenant);
        $account = $this->makeAccount($tenant, $employee, $policy);

        $start = CarbonImmutable::parse('2026-01-01');
        $ids = [];

        for ($i = 0; $i < 27; $i++) {
            $date = $start->addDays($i)->toDateString();
            $request = $this->makeRequest($tenant, $employee, $policy, $account, $membership, $membership, [
                'start_date' => $date,
                'end_date' => $date,
                'quantity' => '1.00',
                'status' => LeaveRequest::STATUS_APPROVED,
                'reason' => 'Sintetis '.$i,
            ]);
            $ids[] = $request->id;
        }

        $this->loginAs($user, $membership, $tenant);

        $page1 = $this->get(route('reports.leave', [
            'year' => '2026',
            'sort' => 'start_date',
            'direction' => 'asc',
            'per_page' => 25,
        ]))->assertOk();

        $pagination1 = $page1->viewData('table')['pagination'];
        $this->assertSame(27, $pagination1['total']);
        $this->assertSame(2, $pagination1['pages']);
        $this->assertSame(1, $pagination1['page']);
        $this->assertCount(25, $page1->viewData('table')['rows']);
        $page1->assertSee('page=2', false);

        $page2 = $this->get(route('reports.leave', [
            'year' => '2026',
            'sort' => 'start_date',
            'direction' => 'asc',
            'per_page' => 25,
            'page' => 2,
        ]))->assertOk();

        $this->assertSame(2, $page2->viewData('table')['pagination']['page']);
        $this->assertCount(2, $page2->viewData('table')['rows']);
        $this->assertSame([$ids[25], $ids[26]], $this->rowIds($page2));

        // Invalid queries are 422 (missing year, bad year, unknown sort/column).
        $this->get(route('reports.leave'))->assertStatus(422);
        $this->get(route('reports.leave', ['year' => 'abcd']))->assertStatus(422);
        $this->get(route('reports.leave', ['year' => '2026', 'sort' => 'salary']))->assertStatus(422);
        $this->get(route('reports.leave', ['year' => '2026', 'columns' => 'nik']))->assertStatus(422);
    }

    /**
     * @return list<string>
     */
    private function rowNames(TestResponse $response): array
    {
        return array_map(
            static fn (array $row): string => (string) $row['cells']['employee']['text'],
            $response->viewData('table')['rows'],
        );
    }

    /**
     * @return list<string>
     */
    private function rowIds(TestResponse $response): array
    {
        return array_map(
            static fn (array $row): string => (string) $row['id'],
            $response->viewData('table')['rows'],
        );
    }
}
