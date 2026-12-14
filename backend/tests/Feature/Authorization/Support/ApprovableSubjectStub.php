<?php

namespace Tests\Feature\Authorization\Support;

use App\Models\Concerns\ApprovableSubject;

final class ApprovableSubjectStub implements ApprovableSubject
{
    public function __construct(
        private readonly ?string $tenantId,
        private readonly ?string $employeeId,
        private readonly ?string $requesterMembershipId,
        private readonly string $status = 'pending',
        private readonly ?string $startDate = null,
        private readonly ?string $resolvedApproverMembershipId = null,
        private readonly ?string $activeDelegationMembershipId = null,
        private readonly bool $pending = true,
        private readonly bool $stalled = false,
    ) {}

    public function tenantId(): ?string
    {
        return $this->tenantId;
    }

    public function employeeId(): ?string
    {
        return $this->employeeId;
    }

    public function requesterMembershipId(): ?string
    {
        return $this->requesterMembershipId;
    }

    public function status(): string
    {
        return $this->status;
    }

    public function startDate(): ?string
    {
        return $this->startDate;
    }

    public function resolvedApproverMembershipId(): ?string
    {
        return $this->resolvedApproverMembershipId;
    }

    public function activeDelegationMembershipId(): ?string
    {
        return $this->activeDelegationMembershipId;
    }

    public function isPending(): bool
    {
        return $this->pending;
    }

    public function isStalled(): bool
    {
        return $this->stalled;
    }
}
