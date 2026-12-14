<?php

namespace App\Domain\Leave;

use App\Domain\Approval\ApprovalEngine;
use App\Domain\Approval\Exceptions\ApprovalException;
use App\Domain\Leave\Exceptions\LeaveConflictException;
use App\Domain\Leave\Exceptions\NoApproverException;
use App\Domain\Leave\Exceptions\RetryableLeaveCancelException;
use App\Domain\Leave\Exceptions\StaleLeaveRequestException;
use App\Models\ApprovalDecision;
use App\Models\ApprovalInstance;
use App\Models\Employee;
use App\Models\IdempotencyRecord;
use App\Models\LeaveAccount;
use App\Models\LeaveLedger;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\Membership;
use App\Models\TenantContext;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditService;
use App\Services\Outbox\IdempotencyService;
use App\Services\Outbox\OutboxService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Leave request lifecycle (A07, T14 contract §3).
 *
 * Create/update only mutate drafts. Submit is strict and atomic: overlap,
 * eligibility, balance, policy effectiveness, attachment scan and the T12
 * approval instance either all succeed or nothing is written. Cancellation
 * before approval marks the request cancelled; cancelling an approved request
 * writes a compensating reversal ledger entry instead of editing the debit.
 */
final class LeaveRequestService
{
    public const IDEMPOTENCY_CREATE = 'leave.request.create';

    public const IDEMPOTENCY_SUBMIT = 'leave.request.submit';

    public const IDEMPOTENCY_CANCEL = 'leave.request.cancel';

    public function __construct(
        private readonly ApprovalEngine $engine,
        private readonly IdempotencyService $idempotency,
        private readonly AuditService $audit,
        private readonly OutboxService $outbox,
        private readonly LeavePolicyCatalog $policies,
        private readonly LeaveAccountService $accounts,
        private readonly LeaveBalanceService $balances,
        private readonly LeaveLedgerService $ledger,
        private readonly LeaveAttachmentService $attachments,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $uploads
     */
    public function createDraft(
        array $data,
        Employee $employee,
        Membership $actor,
        array $uploads = [],
        ?string $correlationId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): LeaveRequest {
        $this->assertTargetTenant($employee);
        $tenantId = (string) TenantContext::tenantId();

        $normalized = $this->normalize($data, $employee);
        $owner = $this->activeMembershipForEmployee($employee);

        if (! $owner instanceof Membership) {
            if (TenantContext::can($actor, 'leave.manage')) {
                // HR/Admin may draft on-behalf for an employee who has not been
                // invited/linked yet. Submit still requires an active employee
                // membership (approval routing); the draft is not orphaned.
                $owner = $actor;
            } else {
                $this->invalid('employee_id', 'Karyawan belum memiliki membership aktif sehingga pengajuan belum dapat disimpan.');
            }
        }

        $key = $this->idempotencyKey($data);
        $hash = $key !== null
            ? $this->idempotency->requestHash([
                'employee_id' => $employee->id,
                'payload' => $normalized,
            ])
            : null;

        return DB::transaction(function () use (
            $tenantId,
            $employee,
            $actor,
            $normalized,
            $owner,
            $key,
            $hash,
            $uploads,
            $correlationId,
            $ipAddress,
            $userAgent,
        ): LeaveRequest {
            if ($key !== null) {
                $begun = $this->idempotency->begin(
                    $tenantId,
                    $actor->id,
                    self::IDEMPOTENCY_CREATE,
                    $key,
                    $hash,
                );

                if ($begun['replayed']) {
                    return $this->replayed($begun['record']);
                }
            }

            $account = $this->accounts->ensure($employee, $normalized['policy'], $normalized['start_date']);

            $request = new LeaveRequest;
            $request->forceFill([
                'tenant_id' => $tenantId,
                'employee_id' => $employee->id,
                'leave_account_id' => $account->id,
                'leave_policy_id' => $normalized['policy']->id,
                'leave_policy_version' => (int) $normalized['policy']->version,
                'requester_membership_id' => $owner->id,
                'requested_by_membership_id' => $actor->id,
                'start_date' => $normalized['start_date'],
                'end_date' => $normalized['end_date'],
                'duration_type' => $normalized['duration_type'],
                'half_day_period' => $normalized['half_day_period'],
                'start_time' => $normalized['start_time'],
                'end_time' => $normalized['end_time'],
                'quantity' => $normalized['quantity'],
                'unit' => $normalized['policy']->unit,
                'request_type' => $normalized['request_type'],
                'reason' => $normalized['reason'],
                'status' => LeaveRequest::STATUS_DRAFT,
                'version' => 1,
                'policy_snapshot' => $normalized['policy']->snapshot(),
            ])->save();

            if ($uploads !== []) {
                $this->attachments->storeMany($request, $uploads);
            }

            $this->audit->recordSuccess(new AuditContext(
                action: 'leave.request.create',
                tenantId: $tenantId,
                actorMembershipId: $actor->id,
                entityType: 'leave_request',
                entityId: $request->id,
                correlationId: $correlationId,
                changedFields: ['employee_id', 'leave_policy_id', 'start_date', 'end_date', 'quantity', 'status'],
                ipAddress: $ipAddress,
                userAgent: $userAgent,
            ));

            if ($key !== null) {
                $this->idempotency->complete($begun['record'], 'leave_request', $request->id);
            }

            return $request;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $uploads
     */
    public function updateDraft(
        LeaveRequest $request,
        array $data,
        Membership $actor,
        array $uploads = [],
        ?string $correlationId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): LeaveRequest {
        $tenantId = (string) TenantContext::tenantId();
        $expectedVersion = (int) ($data['expected_version'] ?? 0);

        return DB::transaction(function () use (
            $tenantId,
            $request,
            $data,
            $actor,
            $uploads,
            $expectedVersion,
            $correlationId,
            $ipAddress,
            $userAgent,
        ): LeaveRequest {
            $row = $this->lockRequest($tenantId, $request->id);

            if ($row->status !== LeaveRequest::STATUS_DRAFT) {
                throw new LeaveConflictException('Hanya draft pengajuan yang dapat diubah.');
            }

            if ((int) $row->version !== $expectedVersion) {
                throw new StaleLeaveRequestException($row);
            }

            $employee = Employee::query()->whereKey($row->employee_id)->first();

            if (! $employee instanceof Employee) {
                throw new LeaveConflictException('Karyawan pengajuan tidak ditemukan.');
            }

            $normalized = $this->normalize(array_merge($data, [
                'employee_id' => $row->employee_id,
            ]), $employee);

            $account = $this->accounts->ensure($employee, $normalized['policy'], $normalized['start_date']);

            $row->forceFill([
                'leave_account_id' => $account->id,
                'leave_policy_id' => $normalized['policy']->id,
                'leave_policy_version' => (int) $normalized['policy']->version,
                'start_date' => $normalized['start_date'],
                'end_date' => $normalized['end_date'],
                'duration_type' => $normalized['duration_type'],
                'half_day_period' => $normalized['half_day_period'],
                'start_time' => $normalized['start_time'],
                'end_time' => $normalized['end_time'],
                'quantity' => $normalized['quantity'],
                'unit' => $normalized['policy']->unit,
                'request_type' => $normalized['request_type'],
                'reason' => $normalized['reason'],
                'policy_snapshot' => $normalized['policy']->snapshot(),
                'version' => ((int) $row->version) + 1,
            ])->save();

            if ($uploads !== []) {
                $this->attachments->storeMany($row, $uploads);
            }

            $this->audit->recordSuccess(new AuditContext(
                action: 'leave.request.update',
                tenantId: $tenantId,
                actorMembershipId: $actor->id,
                entityType: 'leave_request',
                entityId: $row->id,
                correlationId: $correlationId,
                changedFields: ['leave_policy_id', 'start_date', 'end_date', 'quantity', 'reason', 'version'],
                ipAddress: $ipAddress,
                userAgent: $userAgent,
            ));

            return $row;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function submit(
        LeaveRequest $request,
        array $data,
        Membership $actor,
        ?string $correlationId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): LeaveRequest {
        $tenantId = (string) TenantContext::tenantId();
        $expectedVersion = (int) ($data['expected_version'] ?? 0);
        $key = (string) ($data['idempotency_key'] ?? '');

        if ($key === '') {
            $this->invalid('idempotency_key', 'Kunci idempotensi submit wajib diisi.');
        }

        $hash = $this->idempotency->requestHash([
            'leave_request_id' => $request->id,
            'expected_version' => $expectedVersion,
        ]);

        return DB::transaction(function () use (
            $tenantId,
            $request,
            $actor,
            $expectedVersion,
            $key,
            $hash,
            $correlationId,
            $ipAddress,
            $userAgent,
        ): LeaveRequest {
            $begun = $this->idempotency->begin(
                $tenantId,
                $actor->id,
                self::IDEMPOTENCY_SUBMIT,
                $key,
                $hash,
            );

            if ($begun['replayed']) {
                return $this->replayed($begun['record']);
            }

            $employee = $this->lockEmployee($tenantId, (string) $request->employee_id);
            $row = $this->lockRequest($tenantId, $request->id);

            if ($row->status !== LeaveRequest::STATUS_DRAFT) {
                throw new LeaveConflictException('Hanya draft pengajuan yang dapat dikirim.');
            }

            if ((int) $row->version !== $expectedVersion) {
                throw new StaleLeaveRequestException($row);
            }

            $policy = LeavePolicy::query()->whereKey($row->leave_policy_id)->first();

            if (! $policy instanceof LeavePolicy) {
                throw new LeaveConflictException('Data pengajuan tidak lengkap.');
            }

            $account = $this->lockAccount($employee, $policy, (string) $row->startDate());

            $this->assertSubmittable($row, $employee, $policy);
            $this->attachments->assertAllClean($row);
            $this->assertNoOverlap($row);
            $this->assertBalance($row, $policy, $account);

            $owner = $this->membershipForEmployee($employee);

            if ($row->requester_membership_id !== $owner->id) {
                $row->forceFill(['requester_membership_id' => $owner->id]);
            }

            try {
                $this->engine->start($row, $owner, $row->startDate());
            } catch (ApprovalException $exception) {
                throw new NoApproverException($exception->getMessage());
            }

            $row->forceFill([
                'status' => LeaveRequest::STATUS_AWAITING,
                'submitted_at' => now(),
                'version' => ((int) $row->version) + 1,
            ])->save();

            $this->idempotency->complete($begun['record'], 'leave_request', $row->id);

            $this->audit->recordSuccess(new AuditContext(
                action: 'leave.request.submit',
                tenantId: $tenantId,
                actorMembershipId: $actor->id,
                entityType: 'leave_request',
                entityId: $row->id,
                correlationId: $correlationId,
                changedFields: ['status', 'submitted_at', 'version'],
                ipAddress: $ipAddress,
                userAgent: $userAgent,
            ));

            $this->outbox->enqueue(
                tenantId: $tenantId,
                eventType: 'leave.request.submitted',
                payload: [
                    'leave_request_id' => $row->id,
                    'employee_id' => $row->employee_id,
                    'leave_policy_id' => $row->leave_policy_id,
                    'start_date' => $row->startDate(),
                    'end_date' => $row->endDate(),
                    'quantity' => (string) $row->quantity,
                ],
                correlationId: $correlationId,
            );

            return $row;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function cancel(
        LeaveRequest $request,
        array $data,
        Membership $actor,
        ?string $correlationId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): LeaveRequest {
        $tenantId = (string) TenantContext::tenantId();
        $expectedVersion = (int) ($data['expected_version'] ?? 0);
        $reason = trim((string) ($data['reason'] ?? ''));
        $key = $this->idempotencyKey($data);

        if ($reason === '' || mb_strlen($reason) > 200) {
            $this->invalid('reason', 'Alasan pembatalan wajib diisi (1–200 karakter).');
        }

        $hash = $key !== null
            ? $this->idempotency->requestHash([
                'leave_request_id' => $request->id,
                'expected_version' => $expectedVersion,
                'reason' => $reason,
            ])
            : null;

        $attempts = 3;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                return $this->cancelTransaction(
                    tenantId: $tenantId,
                    request: $request,
                    actor: $actor,
                    expectedVersion: $expectedVersion,
                    reason: $reason,
                    key: $key,
                    hash: $hash,
                    correlationId: $correlationId,
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                );
            } catch (RetryableLeaveCancelException $exception) {
                if ($attempt === $attempts) {
                    throw new LeaveConflictException('Pembatalan bertabrakan dengan pengajuan lain. Muat ulang lalu coba lagi.');
                }
            } catch (QueryException $exception) {
                if ($attempt === $attempts || ! $this->isRetryableLock($exception)) {
                    throw $exception;
                }
            }

            usleep(10_000 * $attempt);
        }

        throw new LeaveConflictException('Pembatalan tidak dapat diproses karena konflik konkurensi. Coba lagi.');
    }

    private function cancelTransaction(
        string $tenantId,
        LeaveRequest $request,
        Membership $actor,
        int $expectedVersion,
        string $reason,
        ?string $key,
        ?string $hash,
        ?string $correlationId,
        ?string $ipAddress,
        ?string $userAgent,
    ): LeaveRequest {
        return DB::transaction(function () use (
            $tenantId,
            $request,
            $actor,
            $expectedVersion,
            $reason,
            $key,
            $hash,
            $correlationId,
            $ipAddress,
            $userAgent,
        ): LeaveRequest {
            if ($key !== null) {
                $begun = $this->idempotency->begin(
                    $tenantId,
                    $actor->id,
                    self::IDEMPOTENCY_CANCEL,
                    $key,
                    $hash,
                );

                if ($begun['replayed']) {
                    return $this->replayed($begun['record']);
                }
            }

            // Lock order aligned with T12: approval instance first, then the
            // subject row. If submit created the instance after our pre-check,
            // roll back and retry so the next attempt uses the same order.
            $instance = $this->findApprovalInstance($tenantId, $request->id);
            $lockedInstance = null;

            if ($instance instanceof ApprovalInstance && $instance->isPending()) {
                $lockedInstance = $this->lockApprovalInstance($tenantId, $instance->id);
            }

            $row = $this->lockRequest($tenantId, $request->id);

            if (! in_array($row->status, [
                LeaveRequest::STATUS_DRAFT,
                LeaveRequest::STATUS_SUBMITTED,
                LeaveRequest::STATUS_AWAITING,
                LeaveRequest::STATUS_APPROVED,
            ], true)) {
                throw new LeaveConflictException('Pengajuan pada status ini tidak dapat dibatalkan.');
            }

            if ($row->status === LeaveRequest::STATUS_AWAITING
                && ! $lockedInstance instanceof ApprovalInstance) {
                throw new RetryableLeaveCancelException;
            }

            if ((int) $row->version !== $expectedVersion) {
                throw new StaleLeaveRequestException($row);
            }

            $approved = $row->status === LeaveRequest::STATUS_APPROVED;

            if ($approved) {
                $account = LeaveAccount::query()->whereKey($row->leave_account_id)->first();

                if (! $account instanceof LeaveAccount) {
                    throw new LeaveConflictException('Akun saldo cuti tidak ditemukan.');
                }

                $this->ledger->record(
                    account: $account,
                    request: $row,
                    eventKey: 'leave.reversal:'.$row->id,
                    deltaMinor: LeaveQuantity::toMinor($row->quantity),
                    sourceType: LeaveLedger::SOURCE_REVERSAL,
                    actorMembershipId: $actor->id,
                );

                $row->forceFill(['status' => LeaveRequest::STATUS_REVERSED]);
            } else {
                $this->cancelPendingInstance($row, $lockedInstance, $actor, $reason);
                $row->forceFill(['status' => LeaveRequest::STATUS_CANCELLED]);
            }

            $row->forceFill([
                'cancelled_at' => now(),
                'cancelled_by_membership_id' => $actor->id,
                'cancellation_reason' => $reason,
                'version' => ((int) $row->version) + 1,
            ])->save();

            if ($key !== null) {
                $this->idempotency->complete($begun['record'], 'leave_request', $row->id);
            }

            $action = $approved ? 'leave.request.reversed' : 'leave.request.cancelled';

            $this->audit->recordSuccess(new AuditContext(
                action: $action,
                tenantId: $tenantId,
                actorMembershipId: $actor->id,
                entityType: 'leave_request',
                entityId: $row->id,
                correlationId: $correlationId,
                changedFields: ['status', 'cancellation_reason', 'version'],
                ipAddress: $ipAddress,
                userAgent: $userAgent,
            ));

            $this->outbox->enqueue(
                tenantId: $tenantId,
                eventType: $action,
                payload: [
                    'leave_request_id' => $row->id,
                    'employee_id' => $row->employee_id,
                    'status' => $row->status,
                ],
                correlationId: $correlationId,
            );

            return $row;
        });
    }

    private function assertSubmittable(LeaveRequest $request, Employee $employee, LeavePolicy $policy): void
    {
        $reason = trim((string) $request->reason);

        if ($reason === '' || mb_strlen($reason) > 200) {
            $this->invalid('reason', 'Alasan pengajuan wajib diisi (1–200 karakter).');
        }

        if (! in_array($request->request_type, LeaveRequest::REQUEST_TYPES, true)) {
            $this->invalid('request_type', 'Jenis pengajuan tidak valid.');
        }

        if (! in_array($request->duration_type, LeaveRequest::DURATION_TYPES, true)) {
            $this->invalid('duration_type', 'Tipe durasi tidak valid.');
        }

        if ($employee->status !== 'active') {
            $this->invalid('employee_id', 'Karyawan tidak aktif sehingga tidak dapat mengajukan cuti.');
        }

        if ($employee->join_date !== null && $employee->join_date->toDateString() > (string) $request->startDate()) {
            $this->invalid('start_date', 'Tanggal cuti mendahului tanggal bergabung karyawan.');
        }

        if (! $policy->isEffectiveOn((string) $request->startDate())) {
            $this->invalid('leave_policy_id', 'Kebijakan cuti tidak berlaku pada tanggal pengajuan.');
        }

        try {
            $this->policies->assertDurationAllowed($policy, $request->duration_type);
        } catch (\InvalidArgumentException $exception) {
            $this->invalid('duration_type', $exception->getMessage());
        }

        if ($request->duration_type === LeaveRequest::DURATION_HALF_DAY
            && ! in_array($request->half_day_period, ['AM', 'PM'], true)) {
            $this->invalid('half_day_period', 'Sesi setengah hari wajib dipilih (AM/PM).');
        }

        if ($request->duration_type === LeaveRequest::DURATION_HOUR
            && (blank($request->start_time) || blank($request->end_time))) {
            $this->invalid('start_time', 'Durasi per jam memerlukan jam mulai dan selesai.');
        }
    }

    private function assertNoOverlap(LeaveRequest $request): void
    {
        $others = LeaveRequest::query()
            ->where('employee_id', $request->employee_id)
            ->whereKeyNot($request->id)
            ->whereIn('status', LeaveRequest::ACTIVE_STATUSES)
            ->where('start_date', '<=', (string) $request->endDate())
            ->where('end_date', '>=', (string) $request->startDate())
            ->get();

        $candidate = $this->interval(
            (string) $request->startDate(),
            (string) $request->endDate(),
            $request->duration_type,
            $request->half_day_period,
            $request->start_time,
            $request->end_time,
        );

        foreach ($others as $other) {
            $existing = $this->interval(
                (string) $other->startDate(),
                (string) $other->endDate(),
                $other->duration_type,
                $other->half_day_period,
                $other->start_time,
                $other->end_time,
            );

            if ($candidate[0]->lessThan($existing[1]) && $existing[0]->lessThan($candidate[1])) {
                throw new LeaveConflictException(sprintf(
                    'Tanggal bertumpuk dengan pengajuan aktif lain (%s–%s). Pilih tanggal lain.',
                    $other->startDate(),
                    $other->endDate(),
                ));
            }
        }
    }

    private function assertBalance(LeaveRequest $request, LeavePolicy $policy, LeaveAccount $account): void
    {
        if ($policy->isUnlimited() || $policy->allow_negative) {
            return;
        }

        $requested = LeaveQuantity::toMinor($request->quantity);
        $available = $this->balances->availableMinor($account);

        if ($requested > $available) {
            throw new LeaveConflictException(sprintf(
                'Saldo cuti tidak mencukupi untuk %s hari. Sisa yang dapat diajukan: %s hari.',
                LeaveQuantity::human($requested),
                LeaveQuantity::human(max(0, $available)),
            ));
        }
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function interval(
        string $startDate,
        string $endDate,
        string $durationType,
        ?string $halfDayPeriod,
        ?string $startTime,
        ?string $endTime,
    ): array {
        $timezone = TenantContext::timezone();

        if ($durationType === LeaveRequest::DURATION_FULL_DAY) {
            return [
                CarbonImmutable::parse($startDate.' 00:00:00', $timezone),
                CarbonImmutable::parse($endDate.' 23:59:59', $timezone),
            ];
        }

        if ($durationType === LeaveRequest::DURATION_HALF_DAY && blank($startTime) && blank($endTime)) {
            [$start, $end] = LeaveQuantity::halfDayWindow($halfDayPeriod);

            return [
                CarbonImmutable::parse($startDate.' '.$start, $timezone),
                CarbonImmutable::parse($endDate.' '.$end, $timezone),
            ];
        }

        return [
            CarbonImmutable::parse($startDate.' '.($startTime ?? '00:00:00'), $timezone),
            CarbonImmutable::parse($endDate.' '.($endTime ?? '23:59:59'), $timezone),
        ];
    }

    private function cancelPendingInstance(
        LeaveRequest $request,
        ?ApprovalInstance $instance,
        Membership $actor,
        string $reason,
    ): void {
        if (! $instance instanceof ApprovalInstance || ! $instance->isPending()) {
            return;
        }

        $decision = ApprovalDecision::query()
            ->forTenant((string) $request->tenant_id)
            ->where('approval_instance_id', $instance->id)
            ->first();

        $newVersion = ((int) $instance->version) + 1;

        if (! $decision instanceof ApprovalDecision) {
            $decision = new ApprovalDecision;
            $decision->forceFill([
                'tenant_id' => $request->tenant_id,
                'approval_instance_id' => $instance->id,
                'approver_membership_id' => $actor->id,
                'acted_for_membership_id' => null,
                'delegation_id' => null,
                'decision' => 'cancelled',
                'reason' => $reason,
                'decided_at' => now(),
                'version' => $newVersion,
            ])->save();
        }

        $instance->forceFill([
            'status' => ApprovalInstance::STATUS_CANCELLED,
            'version' => $newVersion,
        ])->save();
    }

    private function findApprovalInstance(string $tenantId, string $requestId): ?ApprovalInstance
    {
        $instance = ApprovalInstance::query()
            ->forTenant($tenantId)
            ->where('approvable_type', 'leave_request')
            ->where('approvable_id', $requestId)
            ->orderByDesc('step_sequence')
            ->first();

        return $instance instanceof ApprovalInstance ? $instance : null;
    }

    private function lockApprovalInstance(string $tenantId, string $instanceId): ApprovalInstance
    {
        $instance = ApprovalInstance::query()
            ->forTenant($tenantId)
            ->whereKey($instanceId)
            ->lockForUpdate()
            ->first();

        if (! $instance instanceof ApprovalInstance) {
            throw new RetryableLeaveCancelException;
        }

        return $instance;
    }

    private function isRetryableLock(QueryException $exception): bool
    {
        $driverCode = $exception->errorInfo[1] ?? null;

        return in_array($driverCode, [1205, 1213], true)
            || str_contains(strtolower($exception->getMessage()), 'deadlock')
            || str_contains(strtolower($exception->getMessage()), 'lock wait timeout');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{policy: LeavePolicy, start_date: string, end_date: string, duration_type: string, half_day_period: ?string, start_time: ?string, end_time: ?string, quantity: string, request_type: string, reason: string}
     */
    private function normalize(array $data, Employee $employee): array
    {
        $policyId = trim((string) ($data['leave_policy_id'] ?? ''));
        $startDate = trim((string) ($data['start_date'] ?? ''));
        $endDate = trim((string) ($data['end_date'] ?? ''));
        $durationType = trim((string) ($data['duration_type'] ?? ''));
        $requestType = trim((string) ($data['request_type'] ?? ''));

        if ($policyId === '') {
            $this->invalid('leave_policy_id', 'Kebijakan cuti wajib dipilih.');
        }

        if (! $this->isDate($startDate) || ! $this->isDate($endDate)) {
            $this->invalid('start_date', 'Tanggal cuti wajib diisi dengan format valid.');
        }

        if ($endDate < $startDate) {
            $this->invalid('end_date', 'Tanggal selesai harus setelah atau sama dengan tanggal mulai.');
        }

        if (! in_array($requestType, LeaveRequest::REQUEST_TYPES, true)) {
            $this->invalid('request_type', 'Jenis pengajuan tidak valid.');
        }

        $policy = $this->policies->find($policyId);

        if (! $policy instanceof LeavePolicy || ! $policy->isEffectiveOn($startDate)) {
            $this->invalid('leave_policy_id', 'Kebijakan cuti tidak aktif untuk tanggal yang dipilih.');
        }

        try {
            $this->policies->assertDurationAllowed($policy, $durationType);
        } catch (\InvalidArgumentException $exception) {
            $this->invalid('duration_type', $exception->getMessage());
        }

        $halfDayPeriod = $durationType === LeaveRequest::DURATION_HALF_DAY
            ? trim((string) ($data['half_day_period'] ?? ''))
            : null;

        if ($durationType === LeaveRequest::DURATION_HALF_DAY
            && ! in_array($halfDayPeriod, ['AM', 'PM'], true)) {
            $this->invalid('half_day_period', 'Sesi setengah hari wajib dipilih (AM/PM).');
        }

        $startTime = $this->timeOrNull($data['start_time'] ?? null);
        $endTime = $this->timeOrNull($data['end_time'] ?? null);

        try {
            $quantity = LeaveQuantity::compute($durationType, $startDate, $endDate, $startTime, $endTime);
        } catch (\InvalidArgumentException $exception) {
            $this->invalid('duration_type', $exception->getMessage());
        }

        if ($quantity <= 0) {
            $this->invalid('quantity', 'Kuantitas cuti harus lebih dari nol.');
        }

        return [
            'policy' => $policy,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'duration_type' => $durationType,
            'half_day_period' => $halfDayPeriod,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'quantity' => LeaveQuantity::fromMinor($quantity),
            'request_type' => $requestType,
            'reason' => mb_substr(trim((string) ($data['reason'] ?? '')), 0, 200),
        ];
    }

    private function activeMembershipForEmployee(Employee $employee): ?Membership
    {
        $membership = Membership::query()
            ->forTenant((string) $employee->tenant_id)
            ->where('employee_id', $employee->id)
            ->where('status', 'active')
            ->first();

        return $membership instanceof Membership ? $membership : null;
    }

    private function membershipForEmployee(Employee $employee): Membership
    {
        $membership = $this->activeMembershipForEmployee($employee);

        if (! $membership instanceof Membership) {
            throw new NoApproverException('Karyawan belum memiliki membership aktif sehingga pengajuan tidak dapat diproses.');
        }

        return $membership;
    }

    private function lockEmployee(string $tenantId, string $employeeId): Employee
    {
        $employee = Employee::query()
            ->forTenant($tenantId)
            ->whereKey($employeeId)
            ->lockForUpdate()
            ->first();

        if (! $employee instanceof Employee) {
            throw new LeaveConflictException('Karyawan pengajuan tidak ditemukan pada tenant aktif.');
        }

        return $employee;
    }

    private function lockAccount(Employee $employee, LeavePolicy $policy, string $date): LeaveAccount
    {
        $account = $this->accounts->ensure($employee, $policy, $date);

        $locked = LeaveAccount::query()
            ->forTenant((string) $employee->tenant_id)
            ->whereKey($account->id)
            ->lockForUpdate()
            ->first();

        if (! $locked instanceof LeaveAccount) {
            throw new LeaveConflictException('Akun saldo cuti tidak ditemukan.');
        }

        return $locked;
    }

    private function lockRequest(string $tenantId, string $id): LeaveRequest
    {
        $row = LeaveRequest::query()
            ->forTenant($tenantId)
            ->whereKey($id)
            ->lockForUpdate()
            ->first();

        if (! $row instanceof LeaveRequest) {
            throw new LeaveConflictException('Pengajuan cuti tidak ditemukan pada tenant aktif.');
        }

        return $row;
    }

    private function replayed(IdempotencyRecord $record): LeaveRequest
    {
        $request = $record->result_id !== null
            ? LeaveRequest::query()->forTenant((string) $record->tenant_id)->whereKey($record->result_id)->first()
            : null;

        if (! $request instanceof LeaveRequest) {
            throw new LeaveConflictException('Retry diterima tetapi hasil sebelumnya tidak ditemukan. Muat ulang halaman.');
        }

        return $request;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function idempotencyKey(array $data): ?string
    {
        $key = $data['idempotency_key'] ?? null;

        return is_string($key) && trim($key) !== '' ? trim($key) : null;
    }

    private function isDate(string $value): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $matches) !== 1) {
            return false;
        }

        return checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1]);
    }

    private function timeOrNull(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $text = trim($value);

        return strlen($text) === 5 ? $text.':00' : $text;
    }

    private function assertTargetTenant(Employee $employee): void
    {
        if (! TenantContext::hasTenant() || $employee->tenant_id !== TenantContext::tenantId()) {
            $this->invalid('employee_id', 'Karyawan tidak berada pada tenant aktif.');
        }
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
