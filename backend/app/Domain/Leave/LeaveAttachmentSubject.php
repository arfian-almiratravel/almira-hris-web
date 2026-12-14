<?php

namespace App\Domain\Leave;

use App\Models\Concerns\AttachmentSubject;
use App\Models\FileObject;
use App\Models\LeaveRequest;

/**
 * Policy adapter that lets a private file be authorised as an attachment of a
 * leave request. The `scanStatus` comes from the file; every ownership/routing
 * decision comes from the parent request.
 */
final class LeaveAttachmentSubject implements AttachmentSubject
{
    public function __construct(
        public readonly FileObject $file,
        public readonly LeaveRequest $request,
    ) {}

    public function tenantId(): string
    {
        return $this->request->tenant_id;
    }

    public function employeeId(): ?string
    {
        return $this->request->employeeId();
    }

    public function requesterMembershipId(): ?string
    {
        return $this->request->requesterMembershipId();
    }

    public function status(): string
    {
        return $this->request->status();
    }

    public function startDate(): ?string
    {
        return $this->request->startDate();
    }

    public function resolvedApproverMembershipId(): ?string
    {
        return $this->request->resolvedApproverMembershipId();
    }

    public function activeDelegationMembershipId(): ?string
    {
        return $this->request->activeDelegationMembershipId();
    }

    public function scanStatus(): string
    {
        return $this->file->scan_status;
    }
}
