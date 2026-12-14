<?php

namespace Tests\Feature\Attendance;

use App\Domain\Approval\SubjectHandlerRegistry;
use App\Domain\Attendance\AttendanceCorrectionHandler;
use App\Models\ApprovalRule;
use App\Models\ApprovalStep;
use App\Models\AttendanceEvent;
use App\Models\Employee;
use App\Models\Membership;
use App\Models\PeriodLock;
use App\Models\Role;
use App\Models\ScheduleAssignment;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Feature\Authorization\AuthorizationTestCase;

/**
 * Shared fixtures for T13 attendance feature tests.
 *
 * Registrar writes go through the explicit no-tenant bypass; HTTP requests
 * then establish the trusted tenant context from the session. The real T13
 * subject handler is registered so approval effects are exercised end-to-end.
 */
abstract class AttendanceTestCase extends AuthorizationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        SubjectHandlerRegistry::flush();
        SubjectHandlerRegistry::register(new AttendanceCorrectionHandler);
    }

    protected function tearDown(): void
    {
        SubjectHandlerRegistry::flush();
        SubjectHandlerRegistry::register(new AttendanceCorrectionHandler);

        parent::tearDown();
    }

    protected function loginAs(User $user, Membership $membership, Tenant $tenant): void
    {
        $role = (string) ($membership->getRoleNames()->first() ?? 'Employee');

        $this->actingAs($user);
        $this->withSession([
            'auth.tenant_id' => $membership->tenant_id,
            'auth.membership_id' => $membership->id,
            'auth.membership_role' => $role,
            'auth.tenant_name' => $tenant->name,
            'auth.authenticated_at' => now()->timestamp,
            'auth.absolute_expires_at' => now()->addHours(12)->timestamp,
        ]);
    }

    protected function makeShift(Tenant $tenant, array $overrides = []): Shift
    {
        return TenantContext::runWithoutTenant(function () use ($tenant, $overrides): Shift {
            $shift = new Shift;
            $shift->forceFill(array_merge([
                'tenant_id' => $tenant->id,
                'name' => 'Reguler',
                'start_time' => '08:00:00',
                'end_time' => '17:00:00',
                'spans_next_day' => false,
                'break_minutes' => 60,
                'effective_from' => '2020-01-01',
                'effective_to' => null,
                'archived_at' => null,
            ], $overrides))->save();

            return $shift;
        });
    }

    protected function assignSchedule(
        Tenant $tenant,
        Employee $employee,
        Shift $shift,
        string $workDate,
        string $status = ScheduleAssignment::STATUS_SCHEDULED,
    ): ScheduleAssignment {
        return TenantContext::runWithoutTenant(function () use ($tenant, $employee, $shift, $workDate, $status): ScheduleAssignment {
            $row = new ScheduleAssignment;
            $row->forceFill([
                'tenant_id' => $tenant->id,
                'employee_id' => $employee->id,
                'shift_id' => $shift->id,
                'work_date' => $workDate,
                'status' => $status,
            ])->save();

            return $row;
        });
    }

    protected function makeEvent(
        Tenant $tenant,
        Employee $employee,
        string $eventType,
        string $occurredAtUtc,
        string $workDate,
        string $source = AttendanceEvent::SOURCE_WEB,
        array $overrides = [],
    ): AttendanceEvent {
        return TenantContext::runWithoutTenant(function () use ($tenant, $employee, $eventType, $occurredAtUtc, $workDate, $source, $overrides): AttendanceEvent {
            $event = new AttendanceEvent;
            $event->forceFill(array_merge([
                'tenant_id' => $tenant->id,
                'employee_id' => $employee->id,
                'client_event_id' => 'seed-'.strtoupper(bin2hex(random_bytes(8))),
                'external_id' => null,
                'event_type' => $eventType,
                'occurred_at' => $occurredAtUtc,
                'received_at' => $occurredAtUtc,
                'work_date' => $workDate,
                'source' => $source,
                'source_ip' => null,
                'source_user_agent' => null,
                'corrects_event_id' => null,
                'status' => AttendanceEvent::STATUS_RECORDED,
                'created_at' => $occurredAtUtc,
            ], $overrides))->save();

            return $event;
        });
    }

    protected function makeLock(Tenant $tenant, Membership $actor, string $periodStart, string $status = PeriodLock::STATUS_LOCKED): PeriodLock
    {
        return TenantContext::runWithoutTenant(function () use ($tenant, $actor, $periodStart, $status): PeriodLock {
            $start = CarbonImmutable::parse($periodStart);
            $lock = new PeriodLock;
            $lock->forceFill([
                'tenant_id' => $tenant->id,
                'period_start' => $start->startOfMonth()->toDateString(),
                'period_end' => $start->endOfMonth()->toDateString(),
                'status' => $status,
                'locked_by_membership_id' => $status === PeriodLock::STATUS_LOCKED ? $actor->id : null,
                'locked_at' => $status === PeriodLock::STATUS_LOCKED ? now() : null,
                'unlocked_by_membership_id' => null,
                'unlocked_at' => null,
                'unlock_reason' => null,
            ])->save();

            return $lock;
        });
    }

    protected function attendanceRule(
        Tenant $tenant,
        string $approverType = 'manager',
        ?string $roleName = null,
    ): ApprovalRule {
        $roleId = $roleName !== null ? Role::findByName($roleName, 'web')->id : null;

        return TenantContext::runWithoutTenant(function () use ($tenant, $approverType, $roleId): ApprovalRule {
            $rule = new ApprovalRule;
            $rule->forceFill([
                'tenant_id' => $tenant->id,
                'feature' => 'attendance_correction',
                'version' => 1,
                'effective_from' => '2020-01-01',
                'effective_to' => null,
                'is_active' => true,
            ])->save();

            $step = new ApprovalStep;
            $step->forceFill([
                'tenant_id' => $tenant->id,
                'approval_rule_id' => $rule->id,
                'sequence' => 1,
                'approver_type' => $approverType,
                'approver_role_id' => $roleId,
                'is_required' => true,
            ])->save();

            return $rule;
        });
    }
}
