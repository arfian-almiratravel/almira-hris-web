<?php

namespace Tests\Feature\Reports;

use App\Models\AttendanceEvent;
use App\Models\Employee;
use App\Models\EmployeePrivate;
use App\Models\EmploymentAssignment;
use App\Models\FileObject;
use App\Models\JobPosition;
use App\Models\Membership;
use App\Models\Notification;
use App\Models\OrgUnit;
use App\Models\ReportExport;
use App\Models\ScheduleAssignment;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\TenantContext;
use App\Notifications\NotificationOutboxHandlers;
use App\Services\Files\FileOwnerRegistry;
use App\Services\Reports\ReportFilters;
use App\Services\Reports\ReportScopeResolver;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Leave\LeaveTestCase;

/**
 * Shared fixtures for T15 report/notification feature tests.
 *
 * Synthetic tenants/employees only. Fixtures are written through the explicit
 * no-tenant bypass; HTTP requests establish the trusted tenant from the session.
 */
abstract class ReportsTestCase extends LeaveTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        FileOwnerRegistry::register('report_export', ReportExport::class);
        NotificationOutboxHandlers::register();
        TenantContext::clear();
    }

    protected function makeOrgUnit(Tenant $tenant, string $name): OrgUnit
    {
        return TenantContext::runWithoutTenant(static fn (): OrgUnit => OrgUnit::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => $name,
        ]));
    }

    protected function assignToOrgUnit(
        Tenant $tenant,
        Employee $employee,
        OrgUnit $orgUnit,
        ?Employee $manager = null,
    ): EmploymentAssignment {
        return TenantContext::runWithoutTenant(static function () use ($tenant, $employee, $orgUnit, $manager): EmploymentAssignment {
            $jobPosition = JobPosition::factory()->create(['tenant_id' => $tenant->id]);

            return EmploymentAssignment::factory()->create([
                'tenant_id' => $tenant->id,
                'employee_id' => $employee->id,
                'org_unit_id' => $orgUnit->id,
                'job_position_id' => $jobPosition->id,
                'job_level_id' => null,
                'grade_id' => null,
                'manager_employee_id' => $manager?->id,
                'effective_from' => '2020-01-01',
                'effective_to' => null,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function makePrivateProfile(Tenant $tenant, Employee $employee, array $overrides = []): EmployeePrivate
    {
        return TenantContext::runWithoutTenant(function () use ($tenant, $employee, $overrides): EmployeePrivate {
            return EmployeePrivate::factory()->create(array_merge([
                'tenant_id' => $tenant->id,
                'employee_id' => $employee->id,
            ], $overrides));
        });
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
    ): AttendanceEvent {
        return TenantContext::runWithoutTenant(function () use ($tenant, $employee, $eventType, $occurredAtUtc, $workDate, $source): AttendanceEvent {
            $event = new AttendanceEvent;
            $event->forceFill([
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
            ])->save();

            return $event;
        });
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function makeReportExport(Tenant $tenant, Membership $owner, array $overrides = []): ReportExport
    {
        return TenantContext::runWithoutTenant(function () use ($tenant, $owner, $overrides): ReportExport {
            $reportType = (string) ($overrides['report_type'] ?? ReportExport::TYPE_ATTENDANCE);
            $snapshot = TenantContext::runForTenant(
                $tenant->id,
                fn (): array => app(ReportScopeResolver::class)->snapshot($owner),
                $owner,
                'Asia/Jakarta',
            );
            $filters = is_array($overrides['filters'] ?? null) ? $overrides['filters'] : [
                'date_from' => '2026-12-01',
                'date_to' => '2026-12-31',
                'org_unit_id' => null,
                'status' => null,
                'sort' => 'work_date',
                'direction' => 'desc',
                'per_page' => 25,
            ];

            $export = new ReportExport;
            $export->forceFill(array_merge([
                'tenant_id' => $tenant->id,
                'requested_by_membership_id' => $owner->id,
                'report_type' => $reportType,
                'format' => ReportExport::FORMAT_CSV,
                'filters' => ReportFilters::normalize($reportType, $filters),
                'filters_hash' => ReportFilters::hash($reportType, $filters),
                'requested_scope' => $snapshot['scope'],
                'requested_scope_hash' => $snapshot['hash'],
                'status' => ReportExport::STATUS_QUEUED,
                'attempts' => 0,
                'correlation_id' => null,
                'started_at' => null,
                'finished_at' => null,
                'expires_at' => null,
                'file_id' => null,
                'error_message' => null,
            ], $overrides))->save();

            return $export;
        });
    }

    /**
     * Attach a clean private CSV file and mark the export succeeded.
     */
    protected function attachCsvFile(
        Tenant $tenant,
        ReportExport $export,
        string $content = "employee_number,employee_name\nEMP-001,Synthetic Employee\n",
        ?string $expiresAt = null,
    ): FileObject {
        return TenantContext::runWithoutTenant(function () use ($tenant, $export, $content, $expiresAt): FileObject {
            $key = 'files/t15/'.$export->id.'/'.$export->id.'.csv';
            Storage::disk('local')->put($key, $content);

            $file = new FileObject;
            $file->forceFill([
                'tenant_id' => $tenant->id,
                'owner_type' => 'report_export',
                'owner_id' => $export->id,
                'storage_disk' => 'local',
                'storage_key' => $key,
                'original_name' => 'laporan-'.$export->report_type.'.csv',
                'mime_type' => 'text/csv',
                'size_bytes' => strlen($content),
                'checksum_sha256' => hash('sha256', $content),
                'scan_status' => FileObject::SCAN_CLEAN,
                'visibility' => FileObject::VISIBILITY_PRIVATE,
                'expires_at' => $expiresAt,
            ])->save();

            $export->forceFill([
                'status' => ReportExport::STATUS_SUCCEEDED,
                'attempts' => max(1, $export->attempts),
                'started_at' => now(),
                'finished_at' => now(),
                'expires_at' => $expiresAt,
                'file_id' => $file->id,
                'error_message' => null,
            ])->save();

            return $file;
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
        ?string $id = null,
    ): Notification {
        return TenantContext::runWithoutTenant(function () use ($tenant, $owner, $data, $readAt, $id): Notification {
            $notification = new Notification;
            $notification->forceFill([
                'id' => $id ?? (string) Str::uuid(),
                'tenant_id' => $tenant->id,
                'type' => 'test.notification',
                'notifiable_type' => (new Membership)->getMorphClass(),
                'notifiable_id' => $owner->id,
                'data' => array_merge([
                    'title' => 'Notifikasi sintetis',
                    'message' => 'Pesan sintetis tanpa PII.',
                    'data_minimal' => [],
                ], $data),
                'read_at' => $readAt,
                'created_at' => now(),
                'updated_at' => now(),
            ])->save();

            return $notification;
        });
    }

    /**
     * @return array{date_from:string,date_to:string}
     */
    protected function monthQuery(): array
    {
        $today = CarbonImmutable::now('Asia/Jakarta');

        return [
            'date_from' => $today->startOfMonth()->toDateString(),
            'date_to' => $today->endOfMonth()->toDateString(),
        ];
    }

    protected function reportDate(): string
    {
        return CarbonImmutable::now('Asia/Jakarta')->startOfMonth()->addDays(10)->toDateString();
    }
}
