<?php

namespace Tests\Feature\Reports;

use App\Jobs\GenerateReportExportJob;
use App\Models\AuditEvent;
use App\Models\FileObject;
use App\Models\LeaveRequest;
use App\Models\ReportExport;
use App\Models\TenantContext;
use App\Services\Reports\ReportExportService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/**
 * T15 integration: forbidden field masking in report/CSV/view-data and the
 * HR/Auditor/tenant authorization matrix on production routes.
 */
class ReportMaskingAccessE2ETest extends ReportsTestCase
{
    /** @var list<string> */
    private const FORBIDDEN_KEY_TOKENS = [
        'nik',
        'npwp',
        'salary',
        'payroll',
        'gaji',
        'address',
        'phone',
        'email',
        'reason',
        'attachment',
    ];

    public function test_reports_csv_and_view_data_never_leak_private_or_payroll_fields(): void
    {
        Queue::fake();

        $tenant = $this->makeTenant('Tenant Masking');
        [$user, $membership] = $this->makeMember($tenant, 'HR');

        $orgUnit = $this->makeOrgUnit($tenant, 'Unit Masking');
        $employee = $this->makeEmployee($tenant, 'EMP-MASK-1', 'Karyawan Masking');
        $this->assignToOrgUnit($tenant, $employee, $orgUnit);

        $this->makePrivateProfile($tenant, $employee, [
            'nik_encrypted' => 'NIK-RAHASIA-998877',
            'npwp_encrypted' => 'NPWP-RAHASIA-112233',
            'address' => 'Alamat Rahasia 42',
            'phone' => '081299998888',
            'email' => 'rahasia-mask@example.invalid',
        ]);

        $shift = $this->makeShift($tenant);
        $date = $this->reportDate();
        $this->assignSchedule($tenant, $employee, $shift, $date);
        $this->makeEvent($tenant, $employee, 'clock_in', $date.' 00:55:00', $date);
        $this->makeEvent($tenant, $employee, 'clock_out', $date.' 09:00:00', $date);

        $policy = $this->makePolicy($tenant);
        $account = $this->makeAccount($tenant, $employee, $policy);
        $leave = $this->makeRequest($tenant, $employee, $policy, $account, $membership, $membership, [
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-11',
            'quantity' => '2.00',
            'status' => LeaveRequest::STATUS_APPROVED,
            'reason' => 'Alasan medis JANGAN-TAMPIL',
        ]);

        $this->loginAs($user, $membership, $tenant);

        $attendance = $this->get(route('reports.attendance', $this->monthQuery()))
            ->assertOk()
            ->assertSee('Karyawan Masking')
            ->assertDontSee('NIK-RAHASIA-998877')
            ->assertDontSee('NPWP-RAHASIA-112233')
            ->assertDontSee('Alamat Rahasia 42')
            ->assertDontSee('081299998888')
            ->assertDontSee('rahasia-mask@example.invalid')
            ->assertDontSee('NIK')
            ->assertDontSee('NPWP')
            ->assertDontSee('salary')
            ->assertDontSee('payroll')
            ->assertDontSee('gaji');

        $this->assertMaskedJson($attendance->viewData('table'));
        $this->assertMaskedJson($attendance->viewData('summary'));

        $leavePage = $this->get(route('reports.leave', ['year' => '2026']))
            ->assertOk()
            ->assertSee('Karyawan Masking')
            ->assertDontSee('Alasan medis JANGAN-TAMPIL')
            ->assertDontSee('Lampiran')
            ->assertDontSee('NIK')
            ->assertDontSee('NPWP')
            ->assertDontSee('salary')
            ->assertDontSee('payroll')
            ->assertDontSee('gaji');

        $this->assertMaskedJson($leavePage->viewData('table'));
        $this->assertMaskedJson($leavePage->viewData('summary'));

        // Real CSV export: fixed columns only, no private fields, no reason.
        $this->post(route('reports.exports.store', array_merge(
            ['report' => ReportExport::TYPE_ATTENDANCE],
            $this->monthQuery(),
        )), [
            'report' => ReportExport::TYPE_ATTENDANCE,
            'format' => 'csv',
        ])->assertRedirect();

        $export = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->firstOrFail());
        (new GenerateReportExportJob($export->id, $tenant->id))->handle(app(ReportExportService::class));

        $export = TenantContext::runWithoutTenant(fn (): ReportExport => ReportExport::query()->withoutGlobalScopes()->findOrFail($export->id));
        $file = TenantContext::runWithoutTenant(fn (): FileObject => FileObject::query()->withoutGlobalScopes()->findOrFail($export->file_id));
        $content = Storage::disk($file->storage_disk)->get($file->storage_key);

        $this->assertIsString($content);
        $header = (string) strtok(trim($content), "\n");
        $this->assertSame(
            'employee_number,employee_name,work_date,shift,scheduled_in,scheduled_out,actual_in,actual_out,status,source',
            $header,
        );

        foreach (self::FORBIDDEN_KEY_TOKENS as $token) {
            $this->assertStringNotContainsString($token, strtolower($header));
        }
        $this->assertStringContainsString('EMP-MASK-1', $content);
        foreach ([
            'NIK-RAHASIA-998877',
            'NPWP-RAHASIA-112233',
            'Alamat Rahasia 42',
            '081299998888',
            'rahasia-mask@example.invalid',
            'Alasan medis JANGAN-TAMPIL',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $content);
        }

        foreach (['NIK', 'NPWP', 'salary', 'payroll', 'gaji', 'reason', 'attachment'] as $column) {
            $this->assertStringNotContainsString($column, $content);
        }

        $detail = $this->get(route('reports.exports.show', $export))
            ->assertOk()
            ->assertDontSee($file->storage_key, false)
            ->assertDontSee('NIK-RAHASIA-998877');

        $exportData = $detail->viewData('export');
        $this->assertSame('succeeded', $exportData['status']);
        $this->assertNotNull($exportData['download_url']);
        $this->assertMaskedJson($exportData);
        $this->assertArrayNotHasKey('storage_key', $exportData);
        $this->assertStringNotContainsString('files/t15', (string) json_encode($exportData, JSON_THROW_ON_ERROR));
    }

    public function test_hr_and_auditor_role_matrix_and_cross_tenant_isolation(): void
    {
        $alpha = $this->makeTenant('Tenant Alpha Access');
        $beta = $this->makeTenant('Tenant Beta Access');

        [$hrUser, $hrMembership] = $this->makeMember($alpha, 'HR');
        [$auditorUser, $auditorMembership] = $this->makeMember($alpha, 'Auditor');
        [$betaHrUser, $betaHrMembership] = $this->makeMember($beta, 'HR');

        $alphaEmployee = $this->makeEmployee($alpha, 'EMP-ALPHA-1', 'Karyawan Alpha Satu');
        $betaEmployee = $this->makeEmployee($beta, 'EMP-BETA-1', 'Karyawan Beta Satu');

        $shift = $this->makeShift($alpha);
        $date = $this->reportDate();
        $this->assignSchedule($alpha, $alphaEmployee, $shift, $date);

        $betaShift = $this->makeShift($beta);
        $this->assignSchedule($beta, $betaEmployee, $betaShift, $date);

        $failed = $this->makeReportExport($alpha, $hrMembership, [
            'status' => ReportExport::STATUS_FAILED,
            'attempts' => 1,
            'error_message' => 'File export gagal dibuat.',
            'correlation_id' => '01ALPHAFAILED0000000000000',
        ]);
        $succeeded = $this->makeReportExport($alpha, $hrMembership, [
            'correlation_id' => '01ALPHASUCCEEDED0000000000',
            'created_at' => now()->addMinute()->toDateTimeString(),
        ]);
        $this->attachCsvFile(
            $alpha,
            $succeeded,
            "employee_number,employee_name\nEMP-ALPHA-1,Karyawan Alpha Satu\n",
            expiresAt: now()->addHour()->toDateTimeString(),
        );
        $betaExport = $this->makeReportExport($beta, $betaHrMembership, [
            'status' => ReportExport::STATUS_FAILED,
            'correlation_id' => '01BETAFAILED00000000000000',
        ]);

        $betaNotification = $this->makeNotification($beta, $betaHrMembership, ['title' => 'Notifikasi Beta']);

        // HR: reports allowed, job status/retry denied.
        $this->loginAs($hrUser, $hrMembership, $alpha);
        $hrHub = $this->get(route('reports.index'))->assertOk();
        $cards = collect($hrHub->viewData('cards'))->keyBy('key');
        $this->assertTrue($cards['attendance']['can']);
        $this->assertTrue($cards['leave']['can']);
        $this->assertFalse($cards['jobs']['can']);

        $this->get(route('reports.attendance', $this->monthQuery()))
            ->assertOk()
            ->assertSee('Karyawan Alpha Satu')
            ->assertDontSee('Karyawan Beta Satu');

        $this->get(route('reports.jobs'))->assertForbidden();

        $this->assertSame(1, TenantContext::runWithoutTenant(fn (): int => AuditEvent::query()
            ->withoutGlobalScopes()
            ->where('action', 'reports.jobs.denied')
            ->where('outcome', AuditEvent::OUTCOME_DENIED)
            ->count()));

        $this->post(route('reports.jobs.retry', $failed))->assertForbidden();
        $this->post(route('reports.jobs.retry', $failed), ['idempotency_key' => 'hr-retry'])->assertForbidden();

        // Cross-tenant ids are 404 for reports, exports, retries and notifications.
        $this->get(route('reports.exports.show', $betaExport))->assertNotFound();
        $this->get(route('reports.exports.download', $betaExport))->assertNotFound();
        $this->post(route('reports.jobs.retry', $betaExport))->assertNotFound();
        $this->post(route('notifications.read', $betaNotification))->assertNotFound();
        $this->get(route('notifications.open', $betaNotification))->assertNotFound();

        // Auditor: job metadata only, no employee reports/export/retry.
        $this->loginAs($auditorUser, $auditorMembership, $alpha);
        $auditorHub = $this->get(route('reports.index'))->assertOk();
        $auditorCards = collect($auditorHub->viewData('cards'))->keyBy('key');
        $this->assertFalse($auditorCards['attendance']['can']);
        $this->assertFalse($auditorCards['leave']['can']);
        $this->assertTrue($auditorCards['jobs']['can']);

        $this->get(route('reports.attendance', $this->monthQuery()))->assertForbidden();
        $this->get(route('reports.leave', ['year' => '2026']))->assertForbidden();

        $this->post(route('reports.exports.store', array_merge(
            ['report' => ReportExport::TYPE_ATTENDANCE],
            $this->monthQuery(),
        )), [
            'report' => ReportExport::TYPE_ATTENDANCE,
            'format' => 'csv',
        ])->assertForbidden();

        $this->get(route('reports.jobs'))
            ->assertOk()
            ->assertSee('01ALPHAFAILED0000000000000')
            ->assertSee('01ALPHASUCCEEDED0000000000')
            ->assertDontSee('01BETAFAILED00000000000000')
            ->assertDontSee('data-t15-retry-form', false)
            ->assertDontSee(route('reports.jobs.retry', $failed), false)
            ->assertDontSee(route('reports.exports.download', $succeeded), false)
            ->assertDontSee('data-t15-download-link', false)
            ->assertSee('data-t15-download-metadata-only', false);

        $this->get(route('reports.exports.show', $failed))->assertForbidden();
        $this->post(route('reports.jobs.retry', $failed))->assertForbidden();
        $this->post(route('reports.jobs.retry', $failed), ['idempotency_key' => 'auditor-retry'])->assertForbidden();

        // Beta HR still sees its own notification and report family.
        $this->loginAs($betaHrUser, $betaHrMembership, $beta);
        $this->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Notifikasi Beta');
        $this->get(route('reports.index'))->assertOk();
    }

    private function assertMaskedJson(mixed $value): void
    {
        $this->assertNoForbiddenJsonKeys($value);

        $json = (string) json_encode($value, JSON_THROW_ON_ERROR);

        foreach ([
            'NIK-RAHASIA-998877',
            'NPWP-RAHASIA-112233',
            'Alamat Rahasia 42',
            '081299998888',
            'rahasia-mask@example.invalid',
            'Alasan medis JANGAN-TAMPIL',
        ] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }
    }

    /**
     * Recursively reject any JSON object key containing a forbidden token, so
     * variants like `nik_encrypted`, `salary_amount`, or `gaji_pokok` cannot
     * slip past an exact-name check.
     */
    private function assertNoForbiddenJsonKeys(mixed $value, string $path = '$'): void
    {
        if (is_object($value)) {
            $value = (array) $value;
        }

        if (! is_array($value)) {
            return;
        }

        foreach ($value as $key => $item) {
            $childPath = $path;

            if (is_string($key)) {
                $normalized = strtolower($key);
                $childPath = $path.'.'.$key;

                foreach (self::FORBIDDEN_KEY_TOKENS as $token) {
                    $this->assertStringNotContainsString(
                        $token,
                        $normalized,
                        sprintf('Unexpected sensitive key "%s" at %s (token "%s").', $key, $childPath, $token),
                    );
                }
            } else {
                $childPath = $path.'['.$key.']';
            }

            $this->assertNoForbiddenJsonKeys($item, $childPath);
        }
    }
}
