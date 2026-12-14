<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\OrgUnitFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string|null $parent_id
 * @property string $type
 * @property string $code
 * @property string $name
 * @property Carbon|null $effective_from
 * @property Carbon|null $effective_to
 * @property Carbon|null $archived_at
 * @property-read OrgUnit|null $parent
 * @property-read Collection<int, OrgUnit> $children
 */
class OrgUnit extends Model
{
    /** @use HasFactory<OrgUnitFactory> */
    use BelongsToTenant, HasFactory, HasUlids;

    protected $fillable = [
        'parent_id',
        'type',
        'code',
        'name',
        'effective_from',
        'effective_to',
        'archived_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'effective_to' => 'date',
            'archived_at' => 'datetime',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(EmploymentAssignment::class);
    }
}
