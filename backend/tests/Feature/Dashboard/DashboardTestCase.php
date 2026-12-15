<?php

namespace Tests\Feature\Dashboard;

use App\Models\ApprovalInstance;
use App\Models\ApprovalRule;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceEvent;
use App\Models\Delegation;
use App\Models\Employee;
use App\Models\EmployeePrivate;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\Notification;
use App\Models\ScheduleAssignment;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Tests\Feature\Leave\LeaveTestCase;

/**
 * Shared fixtures for the role-aware dashboard tests.
 *
 * The dashboard is exercised through real HTTP requests against the production
 * route so the trusted tenant context, permission gate and every query scope
 * are covered. All fixtures are synthetic and written through the explicit
 * no-tenant bypass; no private field is ever seeded into a rendered page.
 */
abstract class DashboardTestCase extends LeaveTestCase
{
    protected function today(): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Jakarta')->startOfDay();
    }

    protected function todayDate(): string
    {
        return $this->today()->toDateString();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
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

    /**
     * Create an attendance event from tenant-local wall-clock time.
     */
    protected function makeEvent(
        Tenant $tenant,
        Employee $employee,
        string $eventType,
        string $localDateTime,
        ?string $workDate = null,
    ): AttendanceEvent {
        $local = CarbonImmutable::parse($localDateTime, 'Asia/Jakarta');
        $utc = $local->utc()->format('Y-m-d H:i:s');

        return TenantContext::runWithoutTenant(function () use ($tenant, $employee, $eventType, $utc, $local, $workDate): AttendanceEvent {
            $event = new AttendanceEvent;
            $event->forceFill([
                'tenant_id' => $tenant->id,
                'employee_id' => $employee->id,
                'client_event_id' => 'seed-'.strtoupper(bin2hex(random_bytes(8))),
                'external_id' => null,
                'event_type' => $eventType,
                'occurred_at' => $utc,
                'received_at' => $utc,
                'work_date' => $workDate ?? $local->toDateString(),
                'source' => AttendanceEvent::SOURCE_WEB,
                'source_ip' => null,
                'source_user_agent' => null,
                'corrects_event_id' => null,
                'status' => AttendanceEvent::STATUS_RECORDED,
                'created_at' => $utc,
            ])->save();

            return $event;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function makeNotification(
        Tenant $tenant,
        Membership $owner,
        array $data = [],
        ?string $readAt = null,
    ): Notification {
        return TenantContext::runWithoutTenant(function () use ($tenant, $owner, $data, $readAt): Notification {
            $notification = new Notification;
            $notification->forceFill([
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenant->id,
                'type' => 'test.notification',
                'notifiable_type' => (new Membership)->getMorphClass(),
                'notifiable_id' => $owner->id,
                'data' => array_merge([
                    'title' => 'Notifikasi sintetis',
                    'message' => 'Pesan sintetis tanpa PII.',
                ], $data),
                'read_at' => $readAt,
                'created_at' => now(),
                'updated_at' => now(),
            ])->save();

            return $notification;
        });
    }

    protected function makeInvitation(Tenant $tenant, ?Membership $inviter = null): Invitation
    {
        return TenantContext::runWithoutTenant(function () use ($tenant, $inviter): Invitation {
            $invited = Membership::factory()->create([
                'tenant_id' => $tenant->id,
                'user_id' => User::factory()->create()->id,
                'employee_id' => null,
                'status' => 'invited',
                'joined_at' => null,
            ]);

            $invitation = new Invitation;
            $invitation->forceFill([
                'tenant_id' => $tenant->id,
                'membership_id' => $invited->id,
                'email' => 'invite-'.strtolower(Str::random(8)).'@example.invalid',
                'token_hash' => hash('sha256', Str::random(40)),
                'status' => 'invited',
                'expires_at' => now()->addHours(72),
                'accepted_at' => null,
                'invited_by_membership_id' => $inviter?->id,
            ])->save();

            return $invitation;
        });
    }

    /**
     * Seed a private profile with unmistakable markers so leakage is provable.
     */
    protected function makePrivateProfile(Tenant $tenant, Employee $employee): EmployeePrivate
    {
        return TenantContext::runWithoutTenant(function () use ($tenant, $employee): EmployeePrivate {
            return EmployeePrivate::factory()->create([
                'tenant_id' => $tenant->id,
                'employee_id' => $employee->id,
                'nik_encrypted' => 'NIK-DASHBOARD-SECRET',
                'npwp_encrypted' => 'NPWP-DASHBOARD-SECRET',
                'address' => 'ALAMAT-DASHBOARD-SECRET',
                'birth_place' => 'TEMPAT-DASHBOARD-SECRET',
                'phone' => '0800-DASHBOARD-SECRET',
                'email' => 'secret-dashboard@example.invalid',
            ]);
        });
    }

    /**
     * Return the in-tenant date offset from today as Y-m-d.
     */
    protected function dateOffset(int $days): string
    {
        return $this->today()->addDays($days)->toDateString();
    }

    /**
     * Create an attendance correction in a given status for one employee.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function makeCorrection(
        Tenant $tenant,
        Employee $employee,
        Membership $requester,
        string $status = AttendanceCorrection::STATUS_DRAFT,
        array $overrides = [],
    ): AttendanceCorrection {
        return TenantContext::runWithoutTenant(function () use ($tenant, $employee, $requester, $status, $overrides): AttendanceCorrection {
            $correction = new AttendanceCorrection;
            $correction->forceFill(array_merge([
                'tenant_id' => $tenant->id,
                'employee_id' => $employee->id,
                'attendance_event_id' => null,
                'correction_type' => AttendanceCorrection::TYPE_ADD,
                'work_date' => $this->todayDate(),
                'old_values' => null,
                'new_values' => ['event_type' => 'clock_in', 'occurred_at' => $this->todayDate().' 08:00:00'],
                'reason' => 'Koreksi sintetis.',
                'status' => $status,
                'requested_by_membership_id' => $requester->id,
                'approved_by_membership_id' => null,
                'version' => 1,
            ], $overrides))->save();

            return $correction;
        });
    }

    /**
     * Create an active, in-window approval delegation for one feature.
     */
    protected function makeDelegation(
        Tenant $tenant,
        Membership $delegator,
        Membership $delegate,
        string $feature = 'leave',
    ): Delegation {
        return TenantContext::runWithoutTenant(function () use ($tenant, $delegator, $delegate, $feature): Delegation {
            $delegation = new Delegation;
            $delegation->forceFill([
                'tenant_id' => $tenant->id,
                'delegator_membership_id' => $delegator->id,
                'delegate_membership_id' => $delegate->id,
                'feature' => $feature,
                'starts_at' => now()->subHour(),
                'ends_at' => now()->addDay(),
                'status' => Delegation::STATUS_ACTIVE,
            ])->save();

            return $delegation;
        });
    }

    /**
     * Create a pending approval assigned to one approver membership.
     */
    protected function makePendingApproval(
        Tenant $tenant,
        Membership $approver,
        string $type = 'leave_request',
    ): ApprovalInstance {
        return TenantContext::runWithoutTenant(function () use ($tenant, $approver, $type): ApprovalInstance {
            $feature = $type === 'attendance_correction' ? 'attendance_correction' : 'leave';

            $rule = new ApprovalRule;
            $rule->forceFill([
                'tenant_id' => $tenant->id,
                'feature' => $feature,
                'version' => 1,
                'effective_from' => '2020-01-01',
                'effective_to' => null,
                'is_active' => true,
            ])->save();

            $instance = new ApprovalInstance;
            $instance->forceFill([
                'tenant_id' => $tenant->id,
                'approvable_type' => $type,
                'approvable_id' => (string) Str::ulid(),
                'approval_rule_id' => $rule->id,
                'approval_rule_version' => 1,
                'step_sequence' => 1,
                'resolved_approver_membership_id' => $approver->id,
                'resolved_from' => 'manager',
                'status' => ApprovalInstance::STATUS_PENDING,
                'version' => 1,
            ])->save();

            return $instance;
        });
    }
}
