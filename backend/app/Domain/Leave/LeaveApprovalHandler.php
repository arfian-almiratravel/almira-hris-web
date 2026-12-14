<?php

namespace App\Domain\Leave;

use App\Domain\Approval\SubjectHandler;
use App\Domain\Leave\Exceptions\LeaveBalanceAtApprovalException;
use App\Models\ApprovalInstance;
use App\Models\Delegation;
use App\Models\Employee;
use App\Models\LeaveAccount;
use App\Models\LeaveLedger;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\Membership;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditService;
use App\Services\Outbox\OutboxService;
use LogicException;

/**
 * T12 subject handler for leave requests (T14 contract §3).
 *
 * `apply()` runs inside the approval engine transaction. Final approval debits
 * the ledger exactly once (idempotent event key); rejection writes no ledger.
 * A T12 cancel of a pending request marks it cancelled without touching the
 * ledger.
 */
final class LeaveApprovalHandler implements SubjectHandler
{
    public function approvableType(): string
    {
        return 'leave_request';
    }

    public function feature(): string
    {
        return 'leave';
    }

    public function lock(string $tenantId, string $subjectId): object
    {
        $request = LeaveRequest::query()
            ->forTenant($tenantId)
            ->whereKey($subjectId)
            ->lockForUpdate()
            ->first();

        if (! $request instanceof LeaveRequest) {
            throw new LogicException('Pengajuan cuti tidak ditemukan.');
        }

        return $request;
    }

    public function requesterMembershipId(string $tenantId, string $subjectId): ?string
    {
        return $this->find($tenantId, $subjectId)?->requesterMembershipId();
    }

    public function employeeId(string $tenantId, string $subjectId): ?string
    {
        return $this->find($tenantId, $subjectId)?->employeeId();
    }

    public function startDate(string $tenantId, string $subjectId): ?string
    {
        return $this->find($tenantId, $subjectId)?->startDate();
    }

    public function status(string $tenantId, string $subjectId): string
    {
        return $this->find($tenantId, $subjectId)?->status() ?? LeaveRequest::STATUS_DRAFT;
    }

    public function apply(
        string $decision,
        object $subject,
        ApprovalInstance $instance,
        Membership $actor,
        ?Membership $actedFor,
        ?Delegation $delegation,
        ?string $correlationId,
    ): void {
        if (! $subject instanceof LeaveRequest) {
            throw new LogicException('Unexpected leave request subject.');
        }

        if (in_array($subject->status, [LeaveRequest::STATUS_APPROVED, LeaveRequest::STATUS_REVERSED], true)
            && $decision === 'approved') {
            return;
        }

        $tenantId = (string) $instance->tenant_id;
        $audit = app(AuditService::class);
        $outbox = app(OutboxService::class);

        if ($decision === 'approved') {
            // Recheck balance under the account row lock immediately before
            // the debit. This closes the window where another submit/approval
            // could have consumed the remaining balance since submission.
            $account = LeaveAccount::query()
                ->forTenant($tenantId)
                ->whereKey($subject->leave_account_id)
                ->lockForUpdate()
                ->first();

            if (! $account instanceof LeaveAccount) {
                throw new LogicException('Akun saldo cuti tidak ditemukan.');
            }

            $policy = LeavePolicy::query()->whereKey($subject->leave_policy_id)->first();
            $requested = LeaveQuantity::toMinor($subject->quantity);
            $projected = app(LeaveBalanceService::class)->ledgerMinor($account) - $requested;

            if ($policy instanceof LeavePolicy
                && ! $policy->isUnlimited()
                && ! $policy->allow_negative
                && $projected < 0) {
                throw new LeaveBalanceAtApprovalException;
            }

            app(LeaveLedgerService::class)->record(
                account: $account,
                request: $subject,
                eventKey: 'leave.approval:'.$subject->id,
                deltaMinor: -$requested,
                sourceType: LeaveLedger::SOURCE_APPROVAL,
                actorMembershipId: $actor->id,
            );

            $subject->forceFill([
                'status' => LeaveRequest::STATUS_APPROVED,
                'decided_at' => now(),
                'version' => ((int) $subject->version) + 1,
            ])->save();

            $audit->recordSuccess(new AuditContext(
                action: 'leave.request.approved',
                tenantId: $tenantId,
                actorMembershipId: $actor->id,
                entityType: 'leave_request',
                entityId: $subject->id,
                correlationId: $correlationId,
                changedFields: ['status', 'decided_at', 'version'],
            ));

            $outbox->enqueue(
                tenantId: $tenantId,
                eventType: 'leave.request.approved',
                payload: [
                    'leave_request_id' => $subject->id,
                    'employee_id' => $subject->employee_id,
                    'quantity' => (string) $subject->quantity,
                ],
                correlationId: $correlationId,
            );

            return;
        }

        if ($decision === 'rejected') {
            $subject->forceFill([
                'status' => LeaveRequest::STATUS_REJECTED,
                'decided_at' => now(),
                'version' => ((int) $subject->version) + 1,
            ])->save();

            $audit->recordSuccess(new AuditContext(
                action: 'leave.request.rejected',
                tenantId: $tenantId,
                actorMembershipId: $actor->id,
                entityType: 'leave_request',
                entityId: $subject->id,
                correlationId: $correlationId,
                changedFields: ['status', 'decided_at', 'version'],
            ));

            $outbox->enqueue(
                tenantId: $tenantId,
                eventType: 'leave.request.rejected',
                payload: [
                    'leave_request_id' => $subject->id,
                    'employee_id' => $subject->employee_id,
                ],
                correlationId: $correlationId,
            );

            return;
        }

        if ($decision === 'cancelled') {
            if ($subject->status === LeaveRequest::STATUS_CANCELLED) {
                return;
            }

            $subject->forceFill([
                'status' => LeaveRequest::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by_membership_id' => $actor->id,
                'version' => ((int) $subject->version) + 1,
            ])->save();

            $audit->recordSuccess(new AuditContext(
                action: 'leave.request.cancelled',
                tenantId: $tenantId,
                actorMembershipId: $actor->id,
                entityType: 'leave_request',
                entityId: $subject->id,
                correlationId: $correlationId,
                changedFields: ['status', 'cancelled_at', 'version'],
            ));

            $outbox->enqueue(
                tenantId: $tenantId,
                eventType: 'leave.request.cancelled',
                payload: [
                    'leave_request_id' => $subject->id,
                    'employee_id' => $subject->employee_id,
                ],
                correlationId: $correlationId,
            );

            return;
        }

        throw new LogicException('Unsupported leave decision.');
    }

    /**
     * @return array<string, mixed>|null
     */
    public function present(string $tenantId, string $subjectId, ApprovalInstance $instance): ?array
    {
        $request = $this->find($tenantId, $subjectId);

        if (! $request instanceof LeaveRequest) {
            return null;
        }

        $employee = Employee::query()->whereKey($request->employee_id)->first();
        $snapshot = $request->policySnapshot();

        return [
            'type' => 'leave_request',
            'id' => $request->id,
            'label' => (string) ($snapshot['name'] ?? 'Cuti'),
            'employee' => [
                'id' => $request->employee_id,
                'name' => $employee instanceof Employee ? $employee->full_name : '—',
                'employee_number' => $employee instanceof Employee ? $employee->employee_number : null,
            ],
            'period' => [
                'start_date' => $request->startDate(),
                'end_date' => $request->endDate(),
            ],
            'detail_url' => route('leave.show', $request),
            'summary' => sprintf(
                '%s hari %s untuk %s–%s.',
                LeaveQuantity::human(LeaveQuantity::toMinor($request->quantity)),
                (string) ($snapshot['name'] ?? 'cuti'),
                $request->startDate(),
                $request->endDate(),
            ),
            'status' => $this->displayStatus($request->status),
            'quantity' => LeaveQuantity::human(LeaveQuantity::toMinor($request->quantity)),
            'unit' => $request->unit,
        ];
    }

    private function find(string $tenantId, string $subjectId): ?LeaveRequest
    {
        return LeaveRequest::query()
            ->forTenant($tenantId)
            ->whereKey($subjectId)
            ->first();
    }

    private function displayStatus(string $status): string
    {
        return match ($status) {
            LeaveRequest::STATUS_AWAITING, LeaveRequest::STATUS_SUBMITTED => 'pending',
            default => $status,
        };
    }
}
