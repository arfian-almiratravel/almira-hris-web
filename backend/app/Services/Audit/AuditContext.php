<?php

namespace App\Services\Audit;

use App\Models\AuditEvent;

/**
 * Immutable description of one audit event to write.
 *
 * Values are never stored, only field *names*; the service redacts them again
 * before persisting. Build one context per action and derive outcomes with
 * `withOutcome()`/`withoutChangedFields()`.
 */
final class AuditContext
{
    /**
     * @param  array<array-key, mixed>  $changedFields
     */
    public function __construct(
        public readonly string $action,
        public readonly ?string $tenantId = null,
        public readonly ?string $actorMembershipId = null,
        public readonly ?string $entityType = null,
        public readonly ?string $entityId = null,
        public readonly ?string $correlationId = null,
        public readonly array $changedFields = [],
        public readonly ?string $ipAddress = null,
        public readonly ?string $userAgent = null,
        public readonly string $outcome = AuditEvent::OUTCOME_SUCCESS,
    ) {}

    public function withOutcome(string $outcome): self
    {
        return new self(
            action: $this->action,
            tenantId: $this->tenantId,
            actorMembershipId: $this->actorMembershipId,
            entityType: $this->entityType,
            entityId: $this->entityId,
            correlationId: $this->correlationId,
            changedFields: $this->changedFields,
            ipAddress: $this->ipAddress,
            userAgent: $this->userAgent,
            outcome: $outcome,
        );
    }

    public function withoutChangedFields(): self
    {
        return new self(
            action: $this->action,
            tenantId: $this->tenantId,
            actorMembershipId: $this->actorMembershipId,
            entityType: $this->entityType,
            entityId: $this->entityId,
            correlationId: $this->correlationId,
            changedFields: [],
            ipAddress: $this->ipAddress,
            userAgent: $this->userAgent,
            outcome: $this->outcome,
        );
    }
}
