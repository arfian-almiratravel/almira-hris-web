<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\EmployeeScoped;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $employee_number
 * @property string $full_name
 * @property string $status
 * @property Carbon|null $join_date
 * @property Carbon|null $end_date
 * @property int $version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read EmployeePrivate|null $privateProfile
 * @property-read Collection<int, EmploymentAssignment> $assignments
 * @property-read Collection<int, Membership> $memberships
 */
class Employee extends Model implements EmployeeScoped
{
    /** @use HasFactory<EmployeeFactory> */
    use BelongsToTenant, HasFactory, HasUlids;

    protected $fillable = [
        'employee_number',
        'full_name',
        'status',
        'join_date',
        'end_date',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'join_date' => 'date',
            'end_date' => 'date',
            'version' => 'integer',
        ];
    }

    public function employeeId(): ?string
    {
        $employeeId = $this->getKey();

        return is_string($employeeId) ? $employeeId : null;
    }

    public function privateProfile(): HasOne
    {
        return $this->hasOne(EmployeePrivate::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(EmploymentAssignment::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }
}
