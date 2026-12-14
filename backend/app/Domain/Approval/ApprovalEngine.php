<?php

namespace App\Domain\Approval;

use App\Domain\Approval\Exceptions\AlreadyDecidedException;
use App\Domain\Approval\Exceptions\ApprovalNotFoundException;
use App\Domain\Approval\Exceptions\DelegationExpiredException;
use App\Domain\Approval\Exceptions\SelfApprovalException;
use App\Domain\Approval\Exceptions\StaleVersionException;
use App\Domain\Approval\Exceptions\StalledApprovalException;
use App\Domain\Approval\Exceptions\SubjectHandlerMissingException;
use App\Domain\Approval\Exceptions\UnauthorizedApprovalException;
use App\Models\ApprovalDecision;
use App\Models\ApprovalInstance;
use App\Models\ApprovalStep;
use App\Models\Delegation;
use App\Models\Membership;
use App\Models\TenantContext;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditService;
use App\Services\Outbox\IdempotencyService;
use App\Services\Outbox\OutboxService;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Generic approval engine for T13 attendance corrections and T14 leave
 * requests (A04, T12 contract).
 *
 * - `start()` snapshots the active rule/version/step and routing result.
 * - `decide()`/`cancel()` lock the instance and subject, verify version,
 *   authorization, delegation and self-approval, then write decision, subject
 *   status, audit and outbox in one transaction.
 * - Idempotency keys are checked before the version check (contract §3.1).
 *
 * The engine never imports subject domain models; a registered
 * {@see SubjectHandler} owns subject locking/effects.
 */
final class ApprovalEngine
{
    public const DECISION_APPROVED = 'approved';

    public const DECISION_REJECTED = 'rejected';

    public const DECISION_CANCELLED = 'cancelled';

    public function __construct(
        private readonly ApprovalRuleResolver $rules,
        private readonly ApproverResolver $approvers,
        private readonly IdempotencyService $idempotency,
        private readonly AuditService $audit,
        private readonly OutboxService $outbox,
    ) {}

    /**
     * Create the pending instance for a submitted subject.
     *
     * Runs in the caller's transaction (T13/T14 submit subject + instance
     * atomically). No eligible approver or missing rule throws before insert so
     * the caller can reject the submit and roll back.
     */
    public function start(ApprovalSubject $subject, Membership $requester, ?string $date = null): ApprovalInstance
    {
        $tenantId = $requester->tenant_id;
        $this->assertTenantContext($tenantId);

        if (! in_array($subject->approvableType(), ['leave_request', 'attendance_correction'], true)) {
            throw new LogicException('Unsupported approval subject type.');
        }

        if ($subject->employeeId() !== null
            && $requester->employee_id !== null
            && $subject->employeeId() !== $requester->employee_id) {
            throw new LogicException('Approval subject employee does not match the requester membership.');
        }

        return DB::transaction(function () use ($subject, $requester, $tenantId, $date): ApprovalInstance {
            $feature = ApprovalInstance::featureForType($subject->approvableType());
            $rule = $this->rules->resolve($tenantId, $feature, $date);

            $step = ApprovalStep::query()
                ->forTenant($tenantId)
                ->where('approval_rule_id', $rule->id)
                ->orderBy('sequence')
                ->first();

            if (! $step instanceof ApprovalStep) {
                throw new Exceptions\ApprovalRuleMissingException;
            }

            $resolved = $this->approvers->resolve($rule, $step, $requester);

            $instance = new ApprovalInstance;
            $instance->forceFill([
                'tenant_id' => $tenantId,
                'approvable_type' => $subject->approvableType(),
                'approvable_id' => $subject->approvableId(),
                'approval_rule_id' => $rule->id,
                'approval_rule_version' => (int) $rule->version,
                'step_sequence' => (int) $step->sequence,
                'resolved_approver_membership_id' => $resolved->membership->id,
                'resolved_from' => $resolved->resolvedFrom,
                'status' => ApprovalInstance::STATUS_PENDING,
                'version' => 1,
            ]);
            $instance->save();

            return $instance;
        });
    }

    /**
     * Approve or reject one pending instance.
     */
    public function decide(
        ApprovalInstance $instance,
        Membership $actor,
        string $decision,
        int $expectedVersion,
        string $idempotencyKey,
        ?string $reason,
        ApprovalRequestContext $context,
    ): ApprovalDecisionResult {
        $tenantId = $actor->tenant_id;
        $this->assertTenantContext($tenantId);

        if (! in_array($decision, [self::DECISION_APPROVED, self::DECISION_REJECTED], true)) {
            throw new LogicException('Invalid approval decision.');
        }

        if ($decision === self::DECISION_REJECTED && ($reason === null || trim($reason) === '')) {
            throw new LogicException('Reject requires a reason.');
        }

        return DB::transaction(function () use ($instance, $actor, $decision, $expectedVersion, $idempotencyKey, $reason, $context, $tenantId): ApprovalDecisionResult {
            $locked = $this->lockInstance($tenantId, $instance->id);

            $hash = $this->idempotency->requestHash([
                'instance_id' => $locked->id,
                'decision' => $decision,
                'expected_version' => $expectedVersion,
                'reason' => $reason,
            ]);

            $begun = $this->idempotency->begin(
                $tenantId,
                $actor->id,
                'approval.decide',
                $idempotencyKey,
                $hash,
            );

            if ($begun['replayed']) {
                return new ApprovalDecisionResult(
                    $locked,
                    $this->existingDecision($tenantId, $locked->id),
                    replayed: true,
                );
            }

            $handler = $this->handlerFor($locked);
            $requesterId = $handler->requesterMembershipId($tenantId, $locked->approvable_id);

            $delegation = $this->assertActorCanDecide($locked, $actor, $requesterId);
            $this->assertExpectedVersion($locked, $expectedVersion);

            $actedFor = $delegation instanceof Delegation
                ? Membership::query()->forTenant($tenantId)->whereKey($locked->resolved_approver_membership_id)->first()
                : null;

            $subject = $handler->lock($tenantId, $locked->approvable_id);

            $newVersion = ((int) $locked->version) + 1;

            $handler->apply($decision, $subject, $locked, $actor, $actedFor, $delegation, $context->correlationId);

            $this->persistDecision(
                instance: $locked,
                actor: $actor,
                actedFor: $actedFor,
                delegation: $delegation,
                decision: $decision,
                reason: $reason,
                version: $newVersion,
            );

            $locked->forceFill([
                'status' => $decision,
                'version' => $newVersion,
            ])->save();

            $this->writeAudit($locked, $actor, $actedFor, $delegation, $decision, $context);
            $this->writeOutbox($locked, $actor, $actedFor, $delegation, $decision, $newVersion, $context);

            $record = $begun['record'];
            $decisionRow = $this->existingDecision($tenantId, $locked->id);

            if ($decisionRow !== null) {
                $this->idempotency->complete($record, 'approval_decision', $decisionRow->id);
            }

            return new ApprovalDecisionResult($locked, $decisionRow, replayed: false);
        });
    }

    /**
     * Cancel a pending instance. Only Admin/HR may cancel through T12, either
     * as resolved approver/delegate or as stalled recovery.
     */
    public function cancel(
        ApprovalInstance $instance,
        Membership $actor,
        int $expectedVersion,
        string $idempotencyKey,
        string $reason,
        ApprovalRequestContext $context,
    ): ApprovalDecisionResult {
        $tenantId = $actor->tenant_id;
        $this->assertTenantContext($tenantId);

        if (trim($reason) === '') {
            throw new LogicException('Cancel requires a reason.');
        }

        return DB::transaction(function () use ($instance, $actor, $expectedVersion, $idempotencyKey, $reason, $context, $tenantId): ApprovalDecisionResult {
            $locked = $this->lockInstance($tenantId, $instance->id);

            $hash = $this->idempotency->requestHash([
                'instance_id' => $locked->id,
                'decision' => self::DECISION_CANCELLED,
                'expected_version' => $expectedVersion,
                'reason' => $reason,
            ]);

            $begun = $this->idempotency->begin(
                $tenantId,
                $actor->id,
                'approval.cancel',
                $idempotencyKey,
                $hash,
            );

            if ($begun['replayed']) {
                return new ApprovalDecisionResult(
                    $locked,
                    $this->existingDecision($tenantId, $locked->id),
                    replayed: true,
                );
            }

            $handler = $this->handlerFor($locked);
            $requesterId = $handler->requesterMembershipId($tenantId, $locked->approvable_id);

            $delegation = $this->assertActorCanCancel($locked, $actor, $requesterId);
            $this->assertExpectedVersion($locked, $expectedVersion);

            $actedFor = $delegation instanceof Delegation
                ? Membership::query()->forTenant($tenantId)->whereKey($locked->resolved_approver_membership_id)->first()
                : null;

            $subject = $handler->lock($tenantId, $locked->approvable_id);

            $newVersion = ((int) $locked->version) + 1;

            $handler->apply(self::DECISION_CANCELLED, $subject, $locked, $actor, $actedFor, $delegation, $context->correlationId);

            $this->persistDecision(
                instance: $locked,
                actor: $actor,
                actedFor: $actedFor,
                delegation: $delegation,
                decision: self::DECISION_CANCELLED,
                reason: $reason,
                version: $newVersion,
            );

            $locked->forceFill([
                'status' => ApprovalInstance::STATUS_CANCELLED,
                'version' => $newVersion,
            ])->save();

            $this->writeAudit($locked, $actor, $actedFor, $delegation, self::DECISION_CANCELLED, $context);
            $this->writeOutbox($locked, $actor, $actedFor, $delegation, self::DECISION_CANCELLED, $newVersion, $context);

            $record = $begun['record'];
            $decisionRow = $this->existingDecision($tenantId, $locked->id);

            if ($decisionRow !== null) {
                $this->idempotency->complete($record, 'approval_decision', $decisionRow->id);
            }

            return new ApprovalDecisionResult($locked, $decisionRow, replayed: false);
        });
    }

    private function lockInstance(string $tenantId, string $instanceId): ApprovalInstance
    {
        $instance = ApprovalInstance::query()
            ->forTenant($tenantId)
            ->whereKey($instanceId)
            ->lockForUpdate()
            ->first();

        if (! $instance instanceof ApprovalInstance) {
            throw new ApprovalNotFoundException;
        }

        return $instance;
    }

    private function handlerFor(ApprovalInstance $instance): SubjectHandler
    {
        $handler = SubjectHandlerRegistry::handler($instance->approvable_type);

        if (! $handler instanceof SubjectHandler) {
            throw new SubjectHandlerMissingException($instance->approvable_type);
        }

        return $handler;
    }

    private function assertActorCanDecide(
        ApprovalInstance $instance,
        Membership $actor,
        ?string $requesterId,
    ): ?Delegation {
        if (! $actor->isActive()) {
            throw new UnauthorizedApprovalException('Membership Anda tidak aktif.');
        }

        if (! $instance->isPending()) {
            throw new AlreadyDecidedException($instance);
        }

        if ($instance->resolved_approver_membership_id === null) {
            throw new StalledApprovalException;
        }

        if ($requesterId !== null && $requesterId === $actor->id) {
            throw new SelfApprovalException;
        }

        if ($instance->isStalled()) {
            throw new StalledApprovalException;
        }

        if ($instance->resolved_approver_membership_id === $actor->id) {
            $this->assertApprovalAct($actor);

            return null;
        }

        // Select the delegation for this exact feature. Only when no matching
        // feature exists do we inspect any delegator→delegate row for 409
        // diagnostics (expired/revoked/future/feature mismatch).
        $delegation = $this->delegationForFeature($instance, $actor, $instance->feature());

        if (! $delegation instanceof Delegation) {
            if ($this->delegationRelationship($instance, $actor) instanceof Delegation) {
                throw new DelegationExpiredException('Delegasi ini tidak berlaku untuk fitur pengajuan tersebut.');
            }

            $this->assertApprovalAct($actor);

            throw new UnauthorizedApprovalException;
        }

        $this->assertDelegationUsable($delegation, $instance->feature());
        $this->assertApprovalAct($actor);

        return $delegation;
    }

    private function assertActorCanCancel(
        ApprovalInstance $instance,
        Membership $actor,
        ?string $requesterId,
    ): ?Delegation {
        if (! $actor->isActive()) {
            throw new UnauthorizedApprovalException('Membership Anda tidak aktif.');
        }

        if (! $instance->isPending()) {
            throw new AlreadyDecidedException($instance);
        }

        // Contract §1/§6: T12 cancel is limited to Admin/HR (approver/delegate)
        // or Admin/HR recovery for a stalled instance.
        if (! TenantContext::can($actor, 'approval.cancel.recovery')) {
            throw new UnauthorizedApprovalException('Hanya Admin/HR yang dapat membatalkan approval.');
        }

        if ($requesterId !== null && $requesterId === $actor->id) {
            throw new SelfApprovalException;
        }

        if ($instance->isStalled()) {
            return $this->cancelDelegationIfAny($instance, $actor);
        }

        $this->assertApprovalAct($actor);

        if ($instance->resolved_approver_membership_id === $actor->id) {
            return null;
        }

        $delegation = $this->delegationForFeature($instance, $actor, $instance->feature());

        if (! $delegation instanceof Delegation) {
            if ($this->delegationRelationship($instance, $actor) instanceof Delegation) {
                throw new DelegationExpiredException('Delegasi ini tidak berlaku untuk fitur pengajuan tersebut.');
            }

            throw new UnauthorizedApprovalException('Anda bukan approver/delegate aktif untuk approval ini.');
        }

        $this->assertDelegationUsable($delegation, $instance->feature());

        return $delegation;
    }

    private function delegationForFeature(
        ApprovalInstance $instance,
        Membership $actor,
        string $feature,
    ): ?Delegation {
        $resolved = $instance->resolved_approver_membership_id;

        if ($resolved === null) {
            return null;
        }

        $delegation = Delegation::query()
            ->forTenant($instance->tenant_id)
            ->where('delegator_membership_id', $resolved)
            ->where('delegate_membership_id', $actor->id)
            ->where('feature', $feature)
            ->orderByDesc('starts_at')
            ->first();

        return $delegation instanceof Delegation ? $delegation : null;
    }

    private function delegationRelationship(ApprovalInstance $instance, Membership $actor): ?Delegation
    {
        $resolved = $instance->resolved_approver_membership_id;

        if ($resolved === null) {
            return null;
        }

        $delegation = Delegation::query()
            ->forTenant($instance->tenant_id)
            ->where('delegator_membership_id', $resolved)
            ->where('delegate_membership_id', $actor->id)
            ->orderByDesc('starts_at')
            ->first();

        return $delegation instanceof Delegation ? $delegation : null;
    }

    private function assertDelegationUsable(Delegation $delegation, string $feature): void
    {
        if ($delegation->feature !== $feature) {
            throw new DelegationExpiredException('Delegasi ini tidak berlaku untuk fitur pengajuan tersebut.');
        }

        if ($delegation->status !== Delegation::STATUS_ACTIVE || ! $delegation->isActiveAt()) {
            throw new DelegationExpiredException;
        }
    }

    private function assertApprovalAct(Membership $actor): void
    {
        if (! TenantContext::can($actor, 'approval.act')) {
            throw new UnauthorizedApprovalException('Membership Anda tidak memiliki izin approval.act.');
        }
    }

    private function cancelDelegationIfAny(ApprovalInstance $instance, Membership $actor): ?Delegation
    {
        $delegation = $this->delegationForFeature($instance, $actor, $instance->feature());

        if (! $delegation instanceof Delegation) {
            return null;
        }

        return $delegation->status === Delegation::STATUS_ACTIVE && $delegation->isActiveAt()
            ? $delegation
            : null;
    }

    private function assertExpectedVersion(ApprovalInstance $instance, int $expectedVersion): void
    {
        if ((int) $instance->version !== $expectedVersion) {
            throw new StaleVersionException($instance);
        }
    }

    private function persistDecision(
        ApprovalInstance $instance,
        Membership $actor,
        ?Membership $actedFor,
        ?Delegation $delegation,
        string $decision,
        ?string $reason,
        int $version,
    ): ApprovalDecision {
        $row = new ApprovalDecision;
        $row->forceFill([
            'tenant_id' => $instance->tenant_id,
            'approval_instance_id' => $instance->id,
            'approver_membership_id' => $actor->id,
            'acted_for_membership_id' => $actedFor?->id,
            'delegation_id' => $delegation?->id,
            'decision' => $decision,
            'reason' => $reason,
            'decided_at' => now(),
            'version' => $version,
        ]);
        $row->save();

        return $row;
    }

    private function existingDecision(string $tenantId, string $instanceId): ?ApprovalDecision
    {
        $row = ApprovalDecision::query()
            ->forTenant($tenantId)
            ->where('approval_instance_id', $instanceId)
            ->first();

        return $row instanceof ApprovalDecision ? $row : null;
    }

    private function writeAudit(
        ApprovalInstance $instance,
        Membership $actor,
        ?Membership $actedFor,
        ?Delegation $delegation,
        string $decision,
        ApprovalRequestContext $context,
    ): void {
        $action = match ($decision) {
            self::DECISION_APPROVED => 'approval.approve',
            self::DECISION_REJECTED => 'approval.reject',
            default => 'approval.cancel',
        };

        $this->audit->recordSuccess(new AuditContext(
            action: $action,
            tenantId: $instance->tenant_id,
            actorMembershipId: $actor->id,
            entityType: 'approval_instance',
            entityId: $instance->id,
            correlationId: $context->correlationId,
            changedFields: [
                'status' => $decision,
                'version' => (int) $instance->version,
                'decision' => $decision,
                'acted_for_membership_id' => $actedFor?->id,
                'delegation_id' => $delegation?->id,
            ],
            ipAddress: $context->ipAddress,
            userAgent: $context->userAgent,
        ));
    }

    private function writeOutbox(
        ApprovalInstance $instance,
        Membership $actor,
        ?Membership $actedFor,
        ?Delegation $delegation,
        string $decision,
        int $version,
        ApprovalRequestContext $context,
    ): void {
        $this->outbox->enqueue(
            tenantId: $instance->tenant_id,
            eventType: 'approval.'.$decision,
            payload: [
                'approval_instance_id' => $instance->id,
                'approvable_type' => $instance->approvable_type,
                'approvable_id' => $instance->approvable_id,
                'decision' => $decision,
                'actor_membership_id' => $actor->id,
                'acted_for_membership_id' => $actedFor?->id,
                'delegation_id' => $delegation?->id,
                'version' => $version,
            ],
            correlationId: $context->correlationId,
        );
    }

    private function assertTenantContext(string $tenantId): void
    {
        if (TenantContext::tenantId() !== $tenantId) {
            throw new LogicException('Approval engine requires the trusted tenant context.');
        }
    }
}
