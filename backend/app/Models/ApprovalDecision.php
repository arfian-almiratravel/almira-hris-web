<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\TenantResource;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Immutable decision for one approval instance (T12, data dictionary §5).
 *
 * Exactly one decision row per instance is enforced by the database unique
 * key. The row records the acting membership, the resolved approver when a
 * delegate acted, and the delegation id for audit reconstruction.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $approval_instance_id
 * @property string $approver_membership_id
 * @property string|null $acted_for_membership_id
 * @property string|null $delegation_id
 * @property string $decision
 * @property string|null $reason
 * @property Carbon $decided_at
 * @property int $version
 * @property-read ApprovalInstance $instance
 * @property-read Membership $approver
 * @property-read Membership|null $actedFor
 * @property-read Delegation|null $delegation
 */
class ApprovalDecision extends Model implements TenantResource
{
    use BelongsToTenant, HasUlids;

    /** Decisions are append-only; the dictionary defines no timestamps. */
    public $timestamps = false;

    protected $fillable = [
        'approval_instance_id',
        'approver_membership_id',
        'acted_for_membership_id',
        'delegation_id',
        'decision',
        'reason',
        'decided_at',
        'version',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'decided_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function instance(): BelongsTo
    {
        return $this->belongsTo(ApprovalInstance::class, 'approval_instance_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'approver_membership_id');
    }

    public function actedFor(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'acted_for_membership_id');
    }

    public function delegation(): BelongsTo
    {
        return $this->belongsTo(Delegation::class);
    }
}
