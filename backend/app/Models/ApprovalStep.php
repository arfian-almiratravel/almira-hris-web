<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\TenantResource;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One ordered approval step inside a rule (T12, data dictionary §5).
 *
 * R1 seeds a single `manager` step. `sequence` and the role/user approver
 * columns are prepared for future multi-level routing; T12 only evaluates the
 * step referenced by each instance snapshot.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $approval_rule_id
 * @property int $sequence
 * @property string $approver_type
 * @property string|null $approver_role_id
 * @property string|null $approver_user_id
 * @property bool $is_required
 * @property-read ApprovalRule $rule
 * @property-read Role|null $role
 * @property-read User|null $user
 */
class ApprovalStep extends Model implements TenantResource
{
    use BelongsToTenant, HasUlids;

    /** Steps are configuration rows; the dictionary defines no timestamps. */
    public $timestamps = false;

    protected $fillable = [
        'approval_rule_id',
        'sequence',
        'approver_type',
        'approver_role_id',
        'approver_user_id',
        'is_required',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'is_required' => 'boolean',
        ];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(ApprovalRule::class, 'approval_rule_id');
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'approver_role_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_user_id');
    }
}
