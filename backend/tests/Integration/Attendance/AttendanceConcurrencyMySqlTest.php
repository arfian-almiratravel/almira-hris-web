<?php

namespace Tests\Integration\Attendance;

use App\Domain\Approval\ApprovalEngine;
use App\Domain\Approval\ApprovalRequestContext;
use App\Domain\Attendance\AttendanceCalendar;
use App\Domain\Attendance\ClockService;
use App\Domain\Attendance\CorrectionService;
use App\Domain\Attendance\Exceptions\DuplicateClockException;
use App\Domain\Attendance\Exceptions\PeriodLockedException;
use App\Domain\Attendance\PeriodLockService;
use App\Models\ApprovalInstance;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceEvent;
use App\Models\AuditEvent;
use App\Models\IdempotencyRecord;
use App\Models\Membership;
use App\Models\OutboxEvent;
use App\Models\PeriodLock;
use App\Models\Tenant;
use App\Models\TenantContext;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

class AttendanceConcurrencyMySqlTest extends AttendanceMySqlTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Carbon::setTestNow(CarbonImmutable::parse('2026-12-13 10:00:00', 'Asia/Jakarta'));

        config(['database.connections.mysql_race' => config('database.connections.mysql')]);
        DB::purge('mysql_race');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_duplicate_client_event_id_is_one_row_and_database_unique(): void
    {
        $tenant = $this->makeTenant('Tenant T13 Duplicate');
        $employee = $this->makeEmployee($tenant, 'EMP-MYSQL-1', 'MySQL Duplicate Employee');
        $membership = $this->makeMember($tenant, 'Employee', $employee);
        $clientId = (string) Str::uuid();

        $first = TenantContext::runForTenant(
            $tenant->id,
            fn (): AttendanceEvent => app(ClockService::class)->clock(
                employee: $employee,
                actor: $membership,
                eventType: AttendanceEvent::TYPE_CLOCK_IN,
                clientEventId: $clientId,
            ),
            $membership,
            'Asia/Jakarta',
        );

        $replay = TenantContext::runForTenant(
            $tenant->id,
            fn (): AttendanceEvent => app(ClockService::class)->clock(
                employee: $employee,
                actor: $membership,
                eventType: AttendanceEvent::TYPE_CLOCK_IN,
                clientEventId: $clientId,
            ),
            $membership,
            'Asia/Jakarta',
        );

        $this->assertSame($first->id, $replay->id);
        $this->assertSame(1, AttendanceEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());

        $this->expectException(QueryException::class);

        TenantContext::runForTenant($tenant->id, function () use ($tenant, $employee, $clientId): void {
            $duplicate = new AttendanceEvent;
            $duplicate->forceFill([
                'tenant_id' => $tenant->id,
                'employee_id' => $employee->id,
                'client_event_id' => $clientId,
                'external_id' => null,
                'event_type' => AttendanceEvent::TYPE_CLOCK_IN,
                'occurred_at' => now('UTC'),
                'received_at' => now('UTC'),
                'work_date' => '2026-12-13',
                'source' => AttendanceEvent::SOURCE_WEB,
                'source_ip' => null,
                'source_user_agent' => null,
                'corrects_event_id' => null,
                'status' => AttendanceEvent::STATUS_RECORDED,
                'created_at' => now('UTC'),
            ])->save();
        }, $membership, 'Asia/Jakarta');
    }

    public function test_distinct_client_ids_are_serialized_to_one_event_and_one_conflict(): void
    {
        $tenant = $this->makeTenant('Tenant T13 Distinct Race');
        $employee = $this->makeEmployee($tenant, 'EMP-MYSQL-8', 'MySQL Distinct Race Employee');
        $membership = $this->makeMember($tenant, 'Employee', $employee);

        $race = DB::connection('mysql_race');
        $race->beginTransaction();
        $race->table('employees')->where('id', $employee->id)->lockForUpdate()->first();

        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        try {
            TenantContext::runForTenant(
                $tenant->id,
                fn (): AttendanceEvent => app(ClockService::class)->clock(
                    employee: $employee,
                    actor: $membership,
                    eventType: AttendanceEvent::TYPE_CLOCK_IN,
                    clientEventId: (string) Str::uuid(),
                ),
                $membership,
                'Asia/Jakarta',
            );

            $this->fail('Expected the employee row lock to time out.');
        } catch (QueryException) {
            // Lock timeout: no event committed.
        } finally {
            $race->rollBack();
            DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
        }

        $this->assertSame(0, AttendanceEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());

        TenantContext::runForTenant(
            $tenant->id,
            fn (): AttendanceEvent => app(ClockService::class)->clock(
                employee: $employee,
                actor: $membership,
                eventType: AttendanceEvent::TYPE_CLOCK_IN,
                clientEventId: (string) Str::uuid(),
            ),
            $membership,
            'Asia/Jakarta',
        );

        try {
            TenantContext::runForTenant(
                $tenant->id,
                fn (): AttendanceEvent => app(ClockService::class)->clock(
                    employee: $employee,
                    actor: $membership,
                    eventType: AttendanceEvent::TYPE_CLOCK_IN,
                    clientEventId: (string) Str::uuid(),
                ),
                $membership,
                'Asia/Jakarta',
            );

            $this->fail('Expected DuplicateClockException for the second distinct key.');
        } catch (DuplicateClockException) {
            // expected: one event survives, the second attempt is a 409.
        }

        $this->assertSame(1, AttendanceEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());
    }

    public function test_overnight_clock_uses_previous_work_date_and_shift_duration(): void
    {
        $tenant = $this->makeTenant('Tenant T13 Overnight');
        $employee = $this->makeEmployee($tenant, 'EMP-MYSQL-2', 'MySQL Overnight Employee');
        $membership = $this->makeMember($tenant, 'Employee', $employee);
        $shift = $this->makeShift($tenant, [
            'name' => 'Malam',
            'start_time' => '22:00:00',
            'end_time' => '06:00:00',
            'spans_next_day' => true,
            'break_minutes' => 60,
        ]);
        $this->assignSchedule($tenant, $employee, $shift, '2026-12-12');

        Carbon::setTestNow(CarbonImmutable::parse('2026-12-13 01:00:00', 'Asia/Jakarta'));

        $event = TenantContext::runForTenant(
            $tenant->id,
            fn (): AttendanceEvent => app(ClockService::class)->clock(
                employee: $employee,
                actor: $membership,
                eventType: AttendanceEvent::TYPE_CLOCK_IN,
                clientEventId: (string) Str::uuid(),
            ),
            $membership,
            'Asia/Jakarta',
        );

        $this->assertSame('2026-12-12', $event->work_date->toDateString());

        $start = AttendanceCalendar::shiftStartUtc($shift, '2026-12-12');
        $end = AttendanceCalendar::shiftEndUtc($shift, '2026-12-12');
        $this->assertSame(480, (int) $start->diffInMinutes($end));
    }

    public function test_period_lock_rejects_correction_before_any_write(): void
    {
        $tenant = $this->makeTenant('Tenant T13 Locked');
        $employee = $this->makeEmployee($tenant, 'EMP-MYSQL-3', 'MySQL Locked Employee');
        $employeeMembership = $this->makeMember($tenant, 'Employee', $employee);
        $hrMembership = $this->makeMember($tenant, 'HR');
        $this->makeAssignment($tenant, $employee);

        TenantContext::runForTenant(
            $tenant->id,
            fn (): PeriodLock => app(PeriodLockService::class)->lock('2026-12', $hrMembership),
            $hrMembership,
            'Asia/Jakarta',
        );

        try {
            TenantContext::runForTenant(
                $tenant->id,
                fn (): AttendanceCorrection => app(CorrectionService::class)->createAndSubmit([
                    'correction_type' => AttendanceCorrection::TYPE_ADD,
                    'work_date' => '2026-12-13',
                    'new_clock_in_at' => '2026-12-13T08:00',
                    'reason' => 'Koreksi ke periode lock.',
                    'client_event_id' => (string) Str::uuid(),
                ], $employee, $employeeMembership),
                $employeeMembership,
                'Asia/Jakarta',
            );

            $this->fail('Expected PeriodLockedException.');
        } catch (PeriodLockedException) {
            // expected
        }

        $this->assertSame(0, AttendanceCorrection::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());
        $this->assertSame(0, ApprovalInstance::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());
    }

    public function test_correction_submit_and_approval_are_atomic_and_original_is_immutable(): void
    {
        $tenant = $this->makeTenant('Tenant T13 Approve');
        $employee = $this->makeEmployee($tenant, 'EMP-MYSQL-4', 'MySQL Correction Employee');
        $managerEmployee = $this->makeEmployee($tenant, 'EMP-MYSQL-5', 'MySQL Manager Employee');
        $employeeMembership = $this->makeMember($tenant, 'Employee', $employee);
        $managerMembership = $this->makeMember($tenant, 'Manager', $managerEmployee);
        $this->makeAssignment($tenant, $employee, $managerEmployee);
        $this->makeAssignment($tenant, $managerEmployee);
        $this->attendanceRule($tenant);

        $original = $this->makeEvent($tenant, $employee, AttendanceEvent::TYPE_CLOCK_IN, '2026-12-13 00:30:00', '2026-12-13', (string) Str::uuid());

        $correction = TenantContext::runForTenant(
            $tenant->id,
            fn (): AttendanceCorrection => app(CorrectionService::class)->createAndSubmit([
                'attendance_event_id' => $original->id,
                'correction_type' => AttendanceCorrection::TYPE_EDIT,
                'work_date' => '2026-12-13',
                'new_clock_in_at' => '2026-12-13T08:05',
                'reason' => 'Jam masuk seharusnya 08:05.',
                'client_event_id' => (string) Str::uuid(),
            ], $employee, $employeeMembership),
            $employeeMembership,
            'Asia/Jakarta',
        );

        $this->assertSame(AttendanceCorrection::STATUS_SUBMITTED, $correction->status);
        $instance = ApprovalInstance::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('approvable_id', $correction->id)
            ->firstOrFail();

        TenantContext::runForTenant(
            $tenant->id,
            fn () => app(ApprovalEngine::class)->decide(
                instance: $instance,
                actor: $managerMembership,
                decision: ApprovalEngine::DECISION_APPROVED,
                expectedVersion: 1,
                idempotencyKey: 'mysql-approve-1',
                reason: null,
                context: new ApprovalRequestContext(correlationId: 'mysql-corr'),
            ),
            $managerMembership,
            'Asia/Jakarta',
        );

        $correction->refresh();
        $this->assertSame(AttendanceCorrection::STATUS_APPLIED, $correction->status);

        $original->refresh();
        $this->assertSame('2026-12-13 00:30:00', $original->occurred_at->toDateTimeString());

        $created = AttendanceEvent::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('source', AttendanceEvent::SOURCE_CORRECTION)
            ->firstOrFail();

        $this->assertSame($original->id, $created->corrects_event_id);
        $this->assertSame('2026-12-13 01:05:00', $created->occurred_at->toDateTimeString());
        $this->assertSame(1, OutboxEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('event_type', 'attendance.correction.applied')->count());
        $this->assertSame(1, ApprovalInstance::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('approvable_id', $correction->id)->count());
    }

    public function test_correction_submit_idempotency_key_replays_without_duplicate_instance(): void
    {
        $tenant = $this->makeTenant('Tenant T13 Replay');
        $employee = $this->makeEmployee($tenant, 'EMP-MYSQL-6', 'MySQL Replay Employee');
        $employeeMembership = $this->makeMember($tenant, 'Employee', $employee);
        $hrMembership = $this->makeMember($tenant, 'HR');
        $this->makeAssignment($tenant, $employee);
        $this->attendanceRule($tenant);
        $this->makeMember($tenant, 'HR');

        $payload = [
            'correction_type' => AttendanceCorrection::TYPE_ADD,
            'work_date' => '2026-12-13',
            'new_clock_in_at' => '2026-12-13T08:00',
            'reason' => 'Replay idempotency.',
            'client_event_id' => (string) Str::uuid(),
        ];

        $first = TenantContext::runForTenant(
            $tenant->id,
            fn (): AttendanceCorrection => app(CorrectionService::class)->createAndSubmit($payload, $employee, $employeeMembership),
            $employeeMembership,
            'Asia/Jakarta',
        );

        $second = TenantContext::runForTenant(
            $tenant->id,
            fn (): AttendanceCorrection => app(CorrectionService::class)->createAndSubmit($payload, $employee, $employeeMembership),
            $employeeMembership,
            'Asia/Jakarta',
        );

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, AttendanceCorrection::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());
        $this->assertSame(1, ApprovalInstance::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());
        $this->assertSame(1, IdempotencyRecord::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());
        $this->assertSame(1, AuditEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('action', 'attendance.correction.submit')->count());
    }

    public function test_tenant_isolation_for_events_corrections_and_locks(): void
    {
        $alpha = $this->makeTenant('Tenant T13 Iso Alpha');
        $beta = $this->makeTenant('Tenant T13 Iso Beta');
        $alphaEmployee = $this->makeEmployee($alpha, 'EMP-MYSQL-7', 'Alpha Employee');
        $alphaMembership = $this->makeMember($alpha, 'Employee', $alphaEmployee);
        $betaMembership = $this->makeMember($beta, 'Employee');

        $event = $this->makeEvent($alpha, $alphaEmployee, AttendanceEvent::TYPE_CLOCK_IN, '2026-12-13 00:30:00', '2026-12-13', (string) Str::uuid());
        $lock = $this->makeLockFor($alpha, $alphaMembership, '2026-12-01');

        $this->assertSame(0, TenantContext::runForTenant($beta->id, fn (): int => AttendanceEvent::query()->whereKey($event->id)->count(), $betaMembership, 'Asia/Jakarta'));
        $this->assertSame(0, TenantContext::runForTenant($beta->id, fn (): int => PeriodLock::query()->whereKey($lock->id)->count(), $betaMembership, 'Asia/Jakarta'));
        $this->assertNull(TenantContext::runForTenant($beta->id, fn () => AttendanceCorrection::query()->whereKey($event->id)->first(), $betaMembership, 'Asia/Jakarta'));
    }

    public function test_period_lock_unlock_and_relock_reuse_one_row_with_audit(): void
    {
        $tenant = $this->makeTenant('Tenant T13 Lock Cycle');
        $hrMembership = $this->makeMember($tenant, 'HR');

        $lock = TenantContext::runForTenant(
            $tenant->id,
            fn (): PeriodLock => app(PeriodLockService::class)->lock('2026-11', $hrMembership),
            $hrMembership,
            'Asia/Jakarta',
        );

        $unlocked = TenantContext::runForTenant(
            $tenant->id,
            fn (): PeriodLock => app(PeriodLockService::class)->unlock($lock, 'Dibuka sementara.', $hrMembership),
            $hrMembership,
            'Asia/Jakarta',
        );

        $this->assertSame(PeriodLock::STATUS_UNLOCKED, $unlocked->status);

        $relocked = TenantContext::runForTenant(
            $tenant->id,
            fn (): PeriodLock => app(PeriodLockService::class)->lock('2026-11', $hrMembership),
            $hrMembership,
            'Asia/Jakarta',
        );

        $this->assertSame($lock->id, $relocked->id);
        $this->assertSame(1, PeriodLock::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());
        $this->assertSame(PeriodLock::STATUS_LOCKED, $relocked->status);
        $this->assertSame(2, AuditEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('action', 'attendance.period_lock.lock')->count());
        $this->assertSame(1, AuditEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('action', 'attendance.period_lock.unlock')->count());
    }

    private function makeLockFor(Tenant $tenant, Membership $actor, string $periodStart): PeriodLock
    {
        return TenantContext::runWithoutTenant(function () use ($tenant, $actor, $periodStart): PeriodLock {
            $start = CarbonImmutable::parse($periodStart);
            $lock = new PeriodLock;
            $lock->forceFill([
                'tenant_id' => $tenant->id,
                'period_start' => $start->startOfMonth()->toDateString(),
                'period_end' => $start->endOfMonth()->toDateString(),
                'status' => PeriodLock::STATUS_LOCKED,
                'locked_by_membership_id' => $actor->id,
                'locked_at' => now(),
                'unlocked_by_membership_id' => null,
                'unlocked_at' => null,
                'unlock_reason' => null,
            ])->save();

            return $lock;
        });
    }
}
