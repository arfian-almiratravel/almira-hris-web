<?php

namespace App\Models;

use App\Domain\Approval\ApprovalSubject;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\RequestSubject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Employee time-off request (A07, data dictionary §4, T14 contract).
 *
 * Implements the T12 {@see ApprovalSubject} contract (submission) and the
 * policy-facing {@see RequestSubject} contract. Approval debits the ledger
 * exactly once via the T14 subject handler; cancellation after approval writes
 * a compensating reversal instead of editing the debit.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $employee_id
 * @property string $leave_account_id
 * @property string $leave_policy_id
 * @property int $leave_policy_version
 * @property string $requester_membership_id
 * @property string $requested_by_membership_id
 * @property Carbon $start_date
 * @property Carbon $end_date
 * @property string $duration_type
 * @property string|null $half_day_period
 * @property string|null $start_time
 * @property string|null $end_time
 * @property string $quantity
 * @property string $unit
 * @property string $request_type
 * @property string $reason
 * @property string $status
 * @property int $version
 * @property array<string, mixed> $policy_snapshot
 * @property Carbon|null $submitted_at
 * @property Carbon|null $decided_at
 * @property string|null $cancellation_reason
 * @property Carbon|null $cancelled_at
 * @property string|null $cancelled_by_membership_id
 * @property-read Employee $employee
 * @property-read LeavePolicy $policy
 * @property-read LeaveAccount $account
 * @property-read Membership $requester
 * @property-read Membership $requestedBy
 * @property-read Collection<int, FileObject> $attachments
 */
class LeaveRequest extends Model implements ApprovalSubject, RequestSubject
{
    use BelongsToTenant, HasUlids;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_AWAITING = 'awaiting_approval';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_REVERSED = 'reversed';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_SUBMITTED,
        self::STATUS_AWAITING,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_CANCELLED,
        self::STATUS_REVERSED,
    ];

    /** Statuses that block a new overlapping request. */
    public const ACTIVE_STATUSES = [
        self::STATUS_SUBMITTED,
        self::STATUS_AWAITING,
        self::STATUS_APPROVED,
    ];

    public const DURATION_FULL_DAY = 'full_day';

    public const DURATION_HALF_DAY = 'half_day';

    public const DURATION_HOUR = 'hour';

    public const DURATION_TYPES = [
        self::DURATION_FULL_DAY,
        self::DURATION_HALF_DAY,
        self::DURATION_HOUR,
    ];

    public const TYPE_LEAVE = 'leave';

    public const TYPE_SICK = 'sick';

    public const TYPE_OTHER = 'other';

    public const REQUEST_TYPES = [self::TYPE_LEAVE, self::TYPE_SICK, self::TYPE_OTHER];

    protected $fillable = [
        'employee_id',
        'leave_account_id',
        'leave_policy_id',
        'leave_policy_version',
        'requester_membership_id',
        'requested_by_membership_id',
        'start_date',
        'end_date',
        'duration_type',
        'half_day_period',
        'start_time',
        'end_time',
        'quantity',
        'unit',
        'request_type',
        'reason',
        'status',
        'version',
        'policy_snapshot',
        'submitted_at',
        'decided_at',
        'cancellation_reason',
        'cancelled_at',
        'cancelled_by_membership_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'quantity' => 'decimal:2',
            'leave_policy_version' => 'integer',
            'version' => 'integer',
            'policy_snapshot' => 'array',
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(LeavePolicy::class, 'leave_policy_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(LeaveAccount::class, 'leave_account_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'requester_membership_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'requested_by_membership_id');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'cancelled_by_membership_id');
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LeaveLedger::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(FileObject::class, 'owner_id')
            ->where('owner_type', 'leave_request');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', self::ACTIVE_STATUSES);
    }

    public function approvableType(): string
    {
        return 'leave_request';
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
        return $this->requester_membership_id;
    }

    public function status(): string
    {
        return $this->status;
    }

    public function startDate(): ?string
    {
        return $this->start_date->toDateString();
    }

    public function endDate(): ?string
    {
        return $this->end_date->toDateString();
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isActiveRequest(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    /**
     * @return array<string, mixed>
     */
    public function policySnapshot(): array
    {
        return $this->policy_snapshot;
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
            ->where('feature', 'leave')
            ->activeWindow()
            ->exists();

        return $exists ? $actor->id : null;
    }

    public function approvalInstance(): ?ApprovalInstance
    {
        $instance = ApprovalInstance::query()
            ->forTenant($this->tenant_id)
            ->where('approvable_type', 'leave_request')
            ->where('approvable_id', $this->getKey())
            ->orderByDesc('step_sequence')
            ->first();

        return $instance instanceof ApprovalInstance ? $instance : null;
    }
}
