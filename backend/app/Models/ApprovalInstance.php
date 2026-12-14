<?php

namespace App\Models;

use App\Domain\Approval\SubjectHandler;
use App\Domain\Approval\SubjectHandlerRegistry;
use App\Models\Concerns\ApprovableSubject;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\TenantResource;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * One approval instance per request/step (T12, data dictionary §5).
 *
 * The instance snapshots the rule id/version and step sequence at submission.
 * The resolved approver is the routing result (manager → HR → Admin fallback)
 * and is never recomputed. `version` is the optimistic lock used by decision
 * writes; every status change increments it.
 *
 * Approvable subjects (T13 attendance corrections, T14 leave requests) are
 * exposed through a process-local {@see SubjectHandlerRegistry}; the approval
 * engine never imports their domain models directly.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $approvable_type
 * @property string $approvable_id
 * @property string $approval_rule_id
 * @property int $approval_rule_version
 * @property int $step_sequence
 * @property string|null $resolved_approver_membership_id
 * @property string $resolved_from
 * @property string $status
 * @property int $version
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read ApprovalRule $rule
 * @property-read Membership|null $resolvedApprover
 * @property-read ApprovalDecision|null $decision
 */
class ApprovalInstance extends Model implements ApprovableSubject, TenantResource
{
    use BelongsToTenant, HasUlids;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'approvable_type',
        'approvable_id',
        'approval_rule_id',
        'approval_rule_version',
        'step_sequence',
        'resolved_approver_membership_id',
        'resolved_from',
        'status',
        'version',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'approval_rule_version' => 'integer',
            'step_sequence' => 'integer',
            'version' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(ApprovalRule::class, 'approval_rule_id');
    }

    public function resolvedApprover(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'resolved_approver_membership_id');
    }

    public function decision(): HasOne
    {
        return $this->hasOne(ApprovalDecision::class, 'approval_instance_id');
    }

    public function feature(): string
    {
        return self::featureForType($this->approvable_type);
    }

    public static function featureForType(string $approvableType): string
    {
        return $approvableType === 'attendance_correction' ? 'attendance_correction' : 'leave';
    }

    public function status(): string
    {
        return $this->status;
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function requesterMembershipId(): ?string
    {
        return $this->handler()?->requesterMembershipId($this->tenant_id, $this->approvable_id);
    }

    public function employeeId(): ?string
    {
        return $this->handler()?->employeeId($this->tenant_id, $this->approvable_id);
    }

    public function startDate(): ?string
    {
        return $this->handler()?->startDate($this->tenant_id, $this->approvable_id);
    }

    public function resolvedApproverMembershipId(): ?string
    {
        return $this->resolved_approver_membership_id;
    }

    /**
     * The current tenant membership id when it is an active delegate for this
     * instance's resolved approver and feature inside the UTC window.
     */
    public function activeDelegationMembershipId(): ?string
    {
        $actor = TenantContext::membership();

        if (! $actor instanceof Membership || ! $actor->isActive()) {
            return null;
        }

        if ($actor->id === $this->resolved_approver_membership_id) {
            return null;
        }

        $resolved = $this->resolved_approver_membership_id;

        if ($resolved === null) {
            return null;
        }

        $delegation = Delegation::query()
            ->forTenant($this->tenant_id)
            ->where('delegator_membership_id', $resolved)
            ->where('delegate_membership_id', $actor->id)
            ->where('feature', $this->feature())
            ->activeWindow()
            ->exists();

        return $delegation ? $actor->id : null;
    }

    /**
     * A pending instance is stalled when its resolved approver, rule, or
     * snapshot step is no longer usable. T12 never re-routes; Admin/HR may
     * cancel a stalled instance as recovery.
     */
    public function isStalled(): bool
    {
        if (! $this->isPending()) {
            return false;
        }

        $resolved = $this->resolved_approver_membership_id;

        if ($resolved === null) {
            return true;
        }

        $approver = Membership::query()
            ->forTenant($this->tenant_id)
            ->whereKey($resolved)
            ->first();

        if (! $approver instanceof Membership || ! $approver->isActive()) {
            return true;
        }

        $rule = ApprovalRule::query()->whereKey($this->approval_rule_id)->first();

        if (! $rule instanceof ApprovalRule || ! $rule->isActiveOn(TenantContext::today())) {
            return true;
        }

        return ! ApprovalStep::query()
            ->where('approval_rule_id', $this->approval_rule_id)
            ->where('sequence', $this->step_sequence)
            ->exists();
    }

    private function handler(): ?SubjectHandler
    {
        return SubjectHandlerRegistry::handler($this->approvable_type);
    }
}
