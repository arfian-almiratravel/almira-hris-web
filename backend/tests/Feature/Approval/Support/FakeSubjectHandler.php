<?php

namespace Tests\Feature\Approval\Support;

use App\Domain\Approval\Exceptions\SubjectNotFoundException;
use App\Domain\Approval\SubjectHandler;
use App\Models\ApprovalInstance;
use App\Models\Delegation;
use App\Models\Membership;
use RuntimeException;

/**
 * In-memory subject handler for T12 tests.
 *
 * T13/T14 handlers will lock rows in their own tables; this fake keeps the
 * same interface so the engine's transaction/decision contract is exercised
 * without those domains.
 */
final class FakeSubjectHandler implements SubjectHandler
{
    /** @var array<string, array<string, array<string, mixed>>> */
    private static array $subjects = [];

    public function __construct(
        private readonly string $type,
        private readonly string $feature,
    ) {}

    public static function reset(): void
    {
        self::$subjects = [];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function put(string $type, string $id, array $data): void
    {
        self::$subjects[$type][$id] = $data;
    }

    public static function statusOf(string $type, string $id): ?string
    {
        $status = self::$subjects[$type][$id]['status'] ?? null;

        return is_string($status) ? $status : null;
    }

    public static function data(string $type, string $id): ?array
    {
        return self::$subjects[$type][$id] ?? null;
    }

    public function approvableType(): string
    {
        return $this->type;
    }

    public function feature(): string
    {
        return $this->feature;
    }

    public function lock(string $tenantId, string $subjectId): object
    {
        $row = self::$subjects[$this->type][$subjectId] ?? null;

        if (! is_array($row) || ($row['tenant_id'] ?? null) !== $tenantId) {
            throw new SubjectNotFoundException;
        }

        return (object) ['id' => $subjectId];
    }

    public function requesterMembershipId(string $tenantId, string $subjectId): ?string
    {
        $row = self::$subjects[$this->type][$subjectId] ?? null;

        if (! is_array($row) || ($row['tenant_id'] ?? null) !== $tenantId) {
            return null;
        }

        $value = $row['requester_membership_id'] ?? null;

        return is_string($value) ? $value : null;
    }

    public function employeeId(string $tenantId, string $subjectId): ?string
    {
        $row = self::$subjects[$this->type][$subjectId] ?? null;

        if (! is_array($row) || ($row['tenant_id'] ?? null) !== $tenantId) {
            return null;
        }

        $value = $row['employee_id'] ?? null;

        return is_string($value) ? $value : null;
    }

    public function startDate(string $tenantId, string $subjectId): ?string
    {
        $row = self::$subjects[$this->type][$subjectId] ?? null;

        if (! is_array($row) || ($row['tenant_id'] ?? null) !== $tenantId) {
            return null;
        }

        $value = $row['start_date'] ?? null;

        return is_string($value) ? $value : null;
    }

    public function status(string $tenantId, string $subjectId): string
    {
        $row = self::$subjects[$this->type][$subjectId] ?? null;

        return is_array($row) ? (string) ($row['status'] ?? 'submitted') : 'submitted';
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
        $id = (string) ($subject->id ?? '');
        $row = self::$subjects[$this->type][$id] ?? null;

        if (! is_array($row)) {
            throw new SubjectNotFoundException;
        }

        if (($row['throw_on_apply'] ?? false) === true) {
            throw new RuntimeException('fake subject handler failure');
        }

        self::$subjects[$this->type][$id]['status'] = match ($decision) {
            'cancelled' => (string) ($row['cancelled_status'] ?? 'cancelled'),
            default => $decision,
        };
        self::$subjects[$this->type][$id]['applied'][] = [
            'decision' => $decision,
            'actor' => $actor->id,
            'acted_for' => $actedFor?->id,
            'delegation_id' => $delegation?->id,
            'correlation' => $correlationId,
        ];
    }

    public function present(string $tenantId, string $subjectId, ApprovalInstance $instance): ?array
    {
        $row = self::$subjects[$this->type][$subjectId] ?? null;

        if (! is_array($row) || ($row['tenant_id'] ?? null) !== $tenantId) {
            return null;
        }

        return [
            'type' => $this->type,
            'id' => $subjectId,
            'label' => (string) ($row['label'] ?? 'Cuti tahunan'),
            'employee' => [
                'id' => $row['employee_id'] ?? null,
                'name' => (string) ($row['employee_name'] ?? 'Synthetic Employee'),
                'employee_number' => $row['employee_number'] ?? null,
            ],
            'period' => $row['period'] ?? [
                'start_date' => $row['start_date'] ?? null,
                'end_date' => $row['end_date'] ?? null,
            ],
            'detail_url' => $row['detail_url'] ?? null,
            'summary' => (string) ($row['summary'] ?? 'Ringkasan pengajuan sintetis.'),
            'status' => (string) ($row['status'] ?? 'submitted'),
            'quantity' => $row['quantity'] ?? null,
            'unit' => $row['unit'] ?? null,
        ];
    }
}
