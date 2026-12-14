<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\TenantResource;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Versioned approval rule for one feature (T12, data dictionary §5).
 *
 * R1 evaluates one level; `approval_steps.sequence` is prepared for
 * multi-level without changing this snapshot. Instances store the rule id and
 * version they were routed with.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $feature
 * @property int $version
 * @property Carbon $effective_from
 * @property Carbon|null $effective_to
 * @property bool $is_active
 * @property-read Collection<int, ApprovalStep> $steps
 */
class ApprovalRule extends Model implements TenantResource
{
    use BelongsToTenant, HasUlids;

    protected $fillable = [
        'feature',
        'version',
        'effective_from',
        'effective_to',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function steps(): HasMany
    {
        return $this->hasMany(ApprovalStep::class);
    }

    public function isActiveOn(string $date): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $from = $this->effective_from->toDateString();
        $to = $this->effective_to?->toDateString();

        return $from <= $date
            && ($to === null || $to >= $date);
    }
}
