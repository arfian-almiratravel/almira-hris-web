<?php

namespace Tests\Feature\Authorization\Support;

use App\Models\Concerns\AttachmentSubject;

final class AttachmentSubjectStub implements AttachmentSubject
{
    public function __construct(
        private readonly ?string $tenantId,
        private readonly ?string $employeeId,
        private readonly ?string $requesterMembershipId,
        private readonly string $scanStatus = 'clean',
        private readonly ?string $resolvedApproverMembershipId = null,
        private readonly ?string $activeDelegationMembershipId = null,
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
        return 'submitted';
    }

    public function startDate(): ?string
    {
        return null;
    }

    public function resolvedApproverMembershipId(): ?string
    {
        return $this->resolvedApproverMembershipId;
    }

    public function activeDelegationMembershipId(): ?string
    {
        return $this->activeDelegationMembershipId;
    }

    public function scanStatus(): string
    {
        return $this->scanStatus;
    }
}
