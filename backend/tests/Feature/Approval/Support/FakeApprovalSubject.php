<?php

namespace Tests\Feature\Approval\Support;

use App\Domain\Approval\ApprovalSubject;

/**
 * Minimal T13/T14 subject used by start() tests without importing domain
 * models that do not exist yet in this task.
 */
final class FakeApprovalSubject implements ApprovalSubject
{
    public function __construct(
        private readonly string $approvableType,
        private readonly string $approvableId,
        private readonly ?string $employeeId,
        private readonly ?string $tenantId = null,
    ) {}

    public function tenantId(): ?string
    {
        return $this->tenantId;
    }

    public function approvableType(): string
    {
        return $this->approvableType;
    }

    public function approvableId(): string
    {
        return $this->approvableId;
    }

    public function employeeId(): ?string
    {
        return $this->employeeId;
    }
}
