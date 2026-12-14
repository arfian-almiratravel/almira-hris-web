<?php

namespace App\Models;

use App\Domain\Approval\ApprovalSubject;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\RequestSubject;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Attendance correction (A06, data dictionary §3).
 *
 * Implements both the T12 {@see ApprovalSubject} contract (submission) and the
 * Policy-facing {@see RequestSubject} contract. Only `draft` rows are editable;
 * the approval effect creates a new immutable event and never changes the
 * original event.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $employee_id
 * @property string|null $attendance_event_id
 * @property string $correction_type
 * @property Carbon $work_date
 * @property array<string, mixed>|null $old_values
 * @property array<string, mixed> $new_values
 * @property string $reason
 * @property string $status
 * @property string $requested_by_membership_id
 * @property string|null $approved_by_membership_id
 * @property int $version
 */
class AttendanceCorrection extends Model implements ApprovalSubject, RequestSubject
{
    use BelongsToTenant, HasUlids;

    public const TYPE_ADD = 'add';

    public const TYPE_EDIT = 'edit';

    public const TYPE_VOID = 'void';

    public const STATUS_DRAFT = 'draft';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_APPLIED = 'applied';

    public const STATUS_CANCELLED = 'cancelled';

    public const TYPES = [self::TYPE_ADD, self::TYPE_EDIT, self::TYPE_VOID];

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_SUBMITTED,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_APPLIED,
        self::STATUS_CANCELLED,
    ];

    protected $fillable = [
        'employee_id',
        'attendance_event_id',
        'correction_type',
        'work_date',
        'old_values',
        'new_values',
        'reason',
        'status',
        'requested_by_membership_id',
        'approved_by_membership_id',
        'version',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'old_values' => 'array',
            'new_values' => 'array',
            'version' => 'integer',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function attendanceEvent(): BelongsTo
    {
        return $this->belongsTo(AttendanceEvent::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'requested_by_membership_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'approved_by_membership_id');
    }

    public function approvableType(): string
    {
        return 'attendance_correction';
    }

    public function approvableId(): string
    {
        return (string) $this->getKey();
    }

    public function employeeId(): ?string
    {
        return $this->employee_id;
    }

    public function requesterMembershipId(): ?string
    {
        return $this->requested_by_membership_id;
    }

    public function status(): string
    {
        return $this->status;
    }

    public function startDate(): ?string
    {
        return $this->work_date->toDateString();
    }

    public function resolvedApproverMembershipId(): ?string
    {
        return $this->approvalInstance()?->resolved_approver_membership_id;
    }

    public function activeDelegationMembershipId(): ?string
    {
        $instance = $this->approvalInstance();
        $actor = TenantContext::membership();

        if (! $instance instanceof ApprovalInstance
            || ! $instance->isPending()
            || ! $actor instanceof Membership
            || ! $actor->isActive()
            || $instance->resolved_approver_membership_id === null
            || $instance->resolved_approver_membership_id === $actor->id) {
            return null;
        }

        $exists = Delegation::query()
            ->forTenant($this->tenant_id)
            ->where('delegator_membership_id', $instance->resolved_approver_membership_id)
            ->where('delegate_membership_id', $actor->id)
            ->where('feature', 'attendance_correction')
            ->activeWindow()
            ->exists();

        return $exists ? $actor->id : null;
    }

    public function approvalInstance(): ?ApprovalInstance
    {
        $instance = ApprovalInstance::query()
            ->forTenant($this->tenant_id)
            ->where('approvable_type', 'attendance_correction')
            ->where('approvable_id', $this->getKey())
            ->orderByDesc('step_sequence')
            ->first();

        return $instance instanceof ApprovalInstance ? $instance : null;
    }
}
