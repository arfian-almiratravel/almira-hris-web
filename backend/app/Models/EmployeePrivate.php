<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\EmployeePrivateFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $employee_id
 * @property string|null $nik_encrypted
 * @property string|null $npwp_encrypted
 * @property Carbon|null $birth_date
 * @property string|null $birth_place
 * @property string|null $gender
 * @property string|null $marital_status
 * @property string|null $religion
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $address
 * @property array<string, string|null>|null $emergency_contact
 */
class EmployeePrivate extends Model
{
    /** @use HasFactory<EmployeePrivateFactory> */
    use BelongsToTenant, HasFactory, HasUlids;

    protected $table = 'employee_private';

    protected $fillable = [
        'employee_id',
        'birth_date',
        'birth_place',
        'gender',
        'marital_status',
        'religion',
        'nik_encrypted',
        'npwp_encrypted',
        'phone',
        'email',
        'address',
        'emergency_contact',
    ];

    /**
     * Sensitive fields stay hidden from serialization. Authorised DTOs must
     * read them explicitly after a T07 field-level policy check.
     *
     * @var list<string>
     */
    protected $hidden = [
        'nik_encrypted',
        'npwp_encrypted',
        'birth_date',
        'birth_place',
        'gender',
        'marital_status',
        'religion',
        'phone',
        'email',
        'address',
        'emergency_contact',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'nik_encrypted' => 'encrypted',
            'npwp_encrypted' => 'encrypted',
            'emergency_contact' => 'array',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
