<?php

namespace App\Domain\Approval;

use App\Models\ApprovalInstance;
use App\Models\Delegation;
use App\Models\Membership;

/**
 * Integration point between the generic approval engine and a concrete
 * subject domain (T13 attendance correction / T14 leave request).
 *
 * The engine owns instance/decision/audit/outbox in one transaction. The
 * handler owns subject-specific locking and effects:
 *  - `lock()` must select the subject row `FOR UPDATE` inside the engine
 *    transaction and return an opaque object for later calls;
 *  - `apply()` changes the subject status (and ledger/event for leave) exactly
 *    once; it must not commit;
 *  - `present()` returns contract-safe view data (never reason/NIK/attachment).
 *
 * Handlers are registered in {@see SubjectHandlerRegistry}; T13/T14 register
 * theirs during boot. Tests register fakes.
 */
interface SubjectHandler
{
    public function approvableType(): string;

    public function feature(): string;

    /**
     * Lock and return the subject row for update.
     */
    public function lock(string $tenantId, string $subjectId): object;

    public function requesterMembershipId(string $tenantId, string $subjectId): ?string;

    public function employeeId(string $tenantId, string $subjectId): ?string;

    public function startDate(string $tenantId, string $subjectId): ?string;

    public function status(string $tenantId, string $subjectId): string;

    /**
     * Apply the decision to the subject. Must run inside the engine transaction.
     */
    public function apply(
        string $decision,
        object $subject,
        ApprovalInstance $instance,
        Membership $actor,
        ?Membership $actedFor,
        ?Delegation $delegation,
        ?string $correlationId,
    ): void;

    /**
     * Safe subject detail for the approval screens.
     *
     * @return array<string, mixed>|null
     */
    public function present(string $tenantId, string $subjectId, ApprovalInstance $instance): ?array;
}
