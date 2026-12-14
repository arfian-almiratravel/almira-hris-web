<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\JobPositionFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $tenant_id
 */
class JobPosition extends Model
{
    /** @use HasFactory<JobPositionFactory> */
    use BelongsToTenant, HasFactory, HasUlids;

    protected $fillable = [
        'code',
        'name',
        'archived_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'archived_at' => 'datetime',
        ];
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(EmploymentAssignment::class);
    }
}
