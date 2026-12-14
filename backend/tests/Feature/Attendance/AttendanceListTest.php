<?php

namespace Tests\Feature\Attendance;

use App\Models\AttendanceEvent;
use Carbon\Carbon;
use Carbon\CarbonImmutable;

class AttendanceListTest extends AttendanceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(CarbonImmutable::parse('2026-12-13 10:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_employee_manager_and_hr_scope_and_kpi_are_server_side(): void
    {
        $tenant = $this->makeTenant('Tenant Attendance List');
        $employeeA = $this->makeEmployee($tenant, 'EMP-LST-1', 'Employee A');
        $employeeB = $this->makeEmployee($tenant, 'EMP-LST-2', 'Employee B');
        $managerEmployee = $this->makeEmployee($tenant, 'EMP-LST-3', 'Manager Employee');

        $this->makeAssignment($tenant, $employeeA, $managerEmployee);
        $this->makeAssignment($tenant, $employeeB, $managerEmployee);
        $this->makeAssignment($tenant, $managerEmployee);

        $shift = $this->makeShift($tenant);
        $this->assignSchedule($tenant, $employeeA, $shift, '2026-12-13');
        $this->assignSchedule($tenant, $employeeB, $shift, '2026-12-13');

        $this->makeEvent($tenant, $employeeA, AttendanceEvent::TYPE_CLOCK_IN, '2026-12-13 01:00:00', '2026-12-13');
        $this->makeEvent($tenant, $employeeA, AttendanceEvent::TYPE_CLOCK_OUT, '2026-12-13 10:00:00', '2026-12-13');
        $this->makeEvent($tenant, $employeeB, AttendanceEvent::TYPE_CLOCK_IN, '2026-12-13 01:20:00', '2026-12-13');

        [$employeeUser, $employeeMembership] = $this->makeMember($tenant, 'Employee', $employeeA);
        [$managerUser, $managerMembership] = $this->makeMember($tenant, 'Manager', $managerEmployee);
        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');

        $this->loginAs($employeeUser, $employeeMembership, $tenant);
        $self = $this->get(route('attendance.index', ['date_from' => '2026-12-13', 'date_to' => '2026-12-13']));
        $self->assertOk();
        $selfData = $self->viewData('table');
        $this->assertCount(1, $selfData['rows']);
        $this->assertSame($employeeA->full_name, $selfData['rows'][0]['cells']['employee']['text']);
        $this->assertSame(1, $self->viewData('kpi')['total']);
        $this->assertSame(1, $self->viewData('kpi')['on_time']);

        $this->loginAs($managerUser, $managerMembership, $tenant);
        $manager = $this->get(route('attendance.index', ['date_from' => '2026-12-13', 'date_to' => '2026-12-13']));
        $manager->assertOk();
        $managerData = $manager->viewData('table');
        $this->assertCount(2, $managerData['rows']);
        $this->assertSame(1, $manager->viewData('kpi')['incomplete']);

        $this->loginAs($hrUser, $hrMembership, $tenant);
        $hr = $this->get(route('attendance.index', ['date_from' => '2026-12-13', 'date_to' => '2026-12-13']));
        $hr->assertOk();
        $this->assertCount(2, $hr->viewData('table')['rows']);
    }

    public function test_source_filter_hides_schedule_only_and_other_source_rows(): void
    {
        $tenant = $this->makeTenant('Tenant Attendance Source Filter');
        $employee = $this->makeEmployee($tenant, 'EMP-LST-9', 'Source Filter Employee');
        $this->makeAssignment($tenant, $employee);

        $shift = $this->makeShift($tenant);
        $this->assignSchedule($tenant, $employee, $shift, '2026-12-12');
        $this->assignSchedule($tenant, $employee, $shift, '2026-12-13');
        // Schedule-only day: no events at all, must disappear under a source filter.
        $this->assignSchedule($tenant, $employee, $shift, '2026-12-14');

        $this->makeEvent($tenant, $employee, AttendanceEvent::TYPE_CLOCK_IN, '2026-12-12 01:00:00', '2026-12-12', AttendanceEvent::SOURCE_MANUAL);
        $this->makeEvent($tenant, $employee, AttendanceEvent::TYPE_CLOCK_OUT, '2026-12-12 10:00:00', '2026-12-12', AttendanceEvent::SOURCE_MANUAL);
        $this->makeEvent($tenant, $employee, AttendanceEvent::TYPE_CLOCK_IN, '2026-12-13 01:00:00', '2026-12-13', AttendanceEvent::SOURCE_WEB);
        $this->makeEvent($tenant, $employee, AttendanceEvent::TYPE_CLOCK_OUT, '2026-12-13 10:00:00', '2026-12-13', AttendanceEvent::SOURCE_WEB);

        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');
        $this->loginAs($hrUser, $hrMembership, $tenant);

        $range = ['date_from' => '2026-12-12', 'date_to' => '2026-12-14'];

        // Baseline: without a source filter every scheduled day is listed.
        $all = $this->get(route('attendance.index', $range));
        $all->assertOk();
        $this->assertCount(3, $all->viewData('table')['rows']);

        $web = $this->get(route('attendance.index', $range + ['source' => AttendanceEvent::SOURCE_WEB]));
        $web->assertOk();
        $webRows = $web->viewData('table')['rows'];
        $this->assertCount(1, $webRows);
        $this->assertSame('13-12-2026', $webRows[0]['cells']['work_date']['text']);
        $this->assertSame('Web', $webRows[0]['cells']['source']['text']);
        $this->assertSame('Tepat waktu', $webRows[0]['cells']['status']['badge']['label']);
        $this->assertSame(1, $web->viewData('kpi')['total']);

        $manual = $this->get(route('attendance.index', $range + ['source' => AttendanceEvent::SOURCE_MANUAL]));
        $manual->assertOk();
        $manualRows = $manual->viewData('table')['rows'];
        $this->assertCount(1, $manualRows);
        $this->assertSame('12-12-2026', $manualRows[0]['cells']['work_date']['text']);
        $this->assertSame('Manual', $manualRows[0]['cells']['source']['text']);
        $this->assertSame('Tepat waktu', $manualRows[0]['cells']['status']['badge']['label']);

        $import = $this->get(route('attendance.index', $range + ['source' => AttendanceEvent::SOURCE_IMPORT]));
        $import->assertOk();
        $this->assertCount(0, $import->viewData('table')['rows']);
        $this->assertSame('Tidak ada hasil', $import->viewData('emptyState')['title']);
    }

    public function test_source_filter_keeps_mixed_source_day_status_and_duration(): void
    {
        $tenant = $this->makeTenant('Tenant Attendance Mixed Source');
        $employee = $this->makeEmployee($tenant, 'EMP-LST-10', 'Mixed Source Employee');
        $this->makeAssignment($tenant, $employee);

        $shift = $this->makeShift($tenant);
        $this->assignSchedule($tenant, $employee, $shift, '2026-12-13');

        // Same work date, two different sources: web clock-in + manual clock-out.
        $this->makeEvent($tenant, $employee, AttendanceEvent::TYPE_CLOCK_IN, '2026-12-13 01:00:00', '2026-12-13', AttendanceEvent::SOURCE_WEB);
        $this->makeEvent($tenant, $employee, AttendanceEvent::TYPE_CLOCK_OUT, '2026-12-13 10:00:00', '2026-12-13', AttendanceEvent::SOURCE_MANUAL);

        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');
        $this->loginAs($hrUser, $hrMembership, $tenant);

        $range = ['date_from' => '2026-12-13', 'date_to' => '2026-12-13'];

        $manual = $this->get(route('attendance.index', $range + ['source' => AttendanceEvent::SOURCE_MANUAL]));
        $manual->assertOk();
        $manualRows = $manual->viewData('table')['rows'];
        $this->assertCount(1, $manualRows);
        $this->assertSame('13-12-2026', $manualRows[0]['cells']['work_date']['text']);
        $this->assertSame('Tepat waktu', $manualRows[0]['cells']['status']['badge']['label']);
        $this->assertSame('8j 0m · ist. 60m', $manualRows[0]['cells']['duration']['text']);
        $this->assertSame('08:00 / 17:00', $manualRows[0]['cells']['actual']['text']);
        $this->assertSame(0, $manual->viewData('kpi')['absent']);
        $this->assertSame(1, $manual->viewData('kpi')['on_time']);

        $web = $this->get(route('attendance.index', $range + ['source' => AttendanceEvent::SOURCE_WEB]));
        $web->assertOk();
        $webRows = $web->viewData('table')['rows'];
        $this->assertCount(1, $webRows);
        $this->assertSame('Tepat waktu', $webRows[0]['cells']['status']['badge']['label']);
        $this->assertSame('8j 0m · ist. 60m', $webRows[0]['cells']['duration']['text']);
        $this->assertSame(0, $web->viewData('kpi')['absent']);
    }

    public function test_source_filter_keeps_event_day_without_schedule_status(): void
    {
        $tenant = $this->makeTenant('Tenant Attendance Unscheduled Event');
        $employee = $this->makeEmployee($tenant, 'EMP-LST-11', 'Unscheduled Event Employee');
        $this->makeAssignment($tenant, $employee);

        // No schedule assignment at all; mixed-source events on the same day.
        $this->makeEvent($tenant, $employee, AttendanceEvent::TYPE_CLOCK_IN, '2026-12-13 01:00:00', '2026-12-13', AttendanceEvent::SOURCE_WEB);
        $this->makeEvent($tenant, $employee, AttendanceEvent::TYPE_CLOCK_OUT, '2026-12-13 10:00:00', '2026-12-13', AttendanceEvent::SOURCE_MANUAL);

        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');
        $this->loginAs($hrUser, $hrMembership, $tenant);

        $this->get(route('attendance.index', ['date_from' => '2026-12-13', 'date_to' => '2026-12-13', 'source' => AttendanceEvent::SOURCE_IMPORT]))
            ->assertOk()
            ->assertViewHas('table', static fn (array $table): bool => $table['rows'] === []);

        $web = $this->get(route('attendance.index', ['date_from' => '2026-12-13', 'date_to' => '2026-12-13', 'source' => AttendanceEvent::SOURCE_WEB]));
        $web->assertOk();
        $rows = $web->viewData('table')['rows'];
        $this->assertCount(1, $rows);
        $this->assertSame('Tepat waktu', $rows[0]['cells']['status']['badge']['label']);
        $this->assertSame('—', $rows[0]['cells']['shift']['text']);
        $this->assertSame('08:00 / 17:00', $rows[0]['cells']['actual']['text']);
        $this->assertSame(0, $web->viewData('kpi')['absent']);
        $this->assertSame(0, $web->viewData('kpi')['incomplete']);
        $this->assertSame(1, $web->viewData('kpi')['on_time']);
    }

    public function test_overnight_duration_and_status_are_correct(): void
    {
        $tenant = $this->makeTenant('Tenant Attendance Overnight List');
        $employee = $this->makeEmployee($tenant, 'EMP-LST-4', 'Overnight List Employee');
        $this->makeAssignment($tenant, $employee);

        $shift = $this->makeShift($tenant, [
            'name' => 'Shift malam',
            'start_time' => '22:00:00',
            'end_time' => '06:00:00',
            'spans_next_day' => true,
            'break_minutes' => 60,
        ]);
        $this->assignSchedule($tenant, $employee, $shift, '2026-12-12');

        $this->makeEvent($tenant, $employee, AttendanceEvent::TYPE_CLOCK_IN, '2026-12-12 15:00:00', '2026-12-12');
        $this->makeEvent($tenant, $employee, AttendanceEvent::TYPE_CLOCK_OUT, '2026-12-12 23:00:00', '2026-12-12');

        [$user, $membership] = $this->makeMember($tenant, 'Employee', $employee);
        $this->loginAs($user, $membership, $tenant);

        $response = $this->get(route('attendance.index', ['date_from' => '2026-12-12', 'date_to' => '2026-12-12']));
        $response->assertOk();

        $row = $response->viewData('table')['rows'][0];
        $this->assertSame('Shift malam', $row['cells']['shift']['text']);
        $this->assertStringContainsString('lintas hari', $row['cells']['shift']['meta']);
        $this->assertSame('7j 0m · ist. 60m', $row['cells']['duration']['text']);
        $this->assertSame('Tepat waktu', $row['cells']['status']['badge']['label']);
    }

    public function test_timezone_change_keeps_stored_work_date_and_uses_tenant_timezone(): void
    {
        $tenant = $this->makeTenant('Tenant Attendance Timezone');
        $employee = $this->makeEmployee($tenant, 'EMP-LST-7', 'Timezone Employee');
        $this->makeAssignment($tenant, $employee);
        $shift = $this->makeShift($tenant);
        $this->assignSchedule($tenant, $employee, $shift, '2026-12-13');
        $event = $this->makeEvent($tenant, $employee, AttendanceEvent::TYPE_CLOCK_IN, '2026-12-13 01:00:00', '2026-12-13');

        $tenant->forceFill(['timezone' => 'Asia/Makassar'])->save();

        [$user, $membership] = $this->makeMember($tenant, 'Employee', $employee);
        $this->loginAs($user, $membership, $tenant);

        $response = $this->get(route('attendance.index', ['date_from' => '2026-12-13', 'date_to' => '2026-12-13']));
        $response->assertOk();
        $this->assertSame('Asia/Makassar', $response->viewData('timezone'));
        $this->assertSame('13-12-2026', $response->viewData('table')['rows'][0]['cells']['work_date']['text']);
        $this->assertSame('2026-12-13', $event->refresh()->work_date->toDateString());
    }

    public function test_auditor_denied_invalid_sort_422_and_cross_tenant_ids_are_ignored(): void
    {
        $tenant = $this->makeTenant('Tenant Attendance Denied');
        $other = $this->makeTenant('Tenant Attendance Other');
        $employee = $this->makeEmployee($tenant, 'EMP-LST-5', 'Denied Employee');
        $otherEmployee = $this->makeEmployee($other, 'EMP-LST-6', 'Other Tenant Employee');
        $this->makeAssignment($tenant, $employee);
        [$auditor, $auditorMembership] = $this->makeMember($tenant, 'Auditor');
        [$hrUser, $hrMembership] = $this->makeMember($tenant, 'HR');

        $this->loginAs($auditor, $auditorMembership, $tenant);
        $this->get(route('attendance.index'))->assertStatus(403);
        $this->get(route('attendance.schedule'))->assertStatus(403);
        $this->get(route('attendance.shifts'))->assertStatus(403);
        $this->get(route('attendance.period-locks.index'))->assertStatus(403);

        $this->loginAs($hrUser, $hrMembership, $tenant);
        $this->get(route('attendance.index', ['sort' => 'salary']))->assertStatus(422);

        $response = $this->get(route('attendance.index', ['employee_id' => $otherEmployee->id]));
        $response->assertOk();
        $this->assertCount(0, $response->viewData('table')['rows']);
    }
}
