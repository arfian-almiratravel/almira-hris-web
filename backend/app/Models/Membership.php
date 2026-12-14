<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\MembershipFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $user_id
 * @property string|null $employee_id
 * @property string $status
 * @property-read User $user
 * @property-read Employee|null $employee
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Invitation> $invitations
 */
class Membership extends Model
{
    /** @use HasFactory<MembershipFactory> */
    use BelongsToTenant, HasFactory, HasRoles, HasUlids {
        HasRoles::assignRole as private spatieAssignRole;
        HasRoles::removeRole as private spatieRemoveRole;
        HasRoles::syncRoles as private spatieSyncRoles;
    }

    protected $fillable = [
        'user_id',
        'employee_id',
        'status',
        'joined_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'joined_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class);
    }

    /**
     * Membership resolution happens before a tenant context exists (login,
     * tenant selection). It stays outside the global tenant scope; callers must
     * use `forTenant()` or constrain tenant_id explicitly.
     */
    public static function tenantScopeEnabled(): bool
    {
        return false;
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function employeeId(): ?string
    {
        $employeeId = $this->getAttribute('employee_id');

        return is_string($employeeId) ? $employeeId : null;
    }

    public function assignRole(...$roles): static
    {
        $this->spatieAssignRole(...$roles);
        TenantContext::forgetMembershipPermissions($this->tenant_id, $this->id);

        return $this;
    }

    public function removeRole(...$role): static
    {
        $this->spatieRemoveRole(...$role);
        TenantContext::forgetMembershipPermissions($this->tenant_id, $this->id);

        return $this;
    }

    public function syncRoles(...$roles): static
    {
        $this->spatieSyncRoles(...$roles);
        TenantContext::forgetMembershipPermissions($this->tenant_id, $this->id);

        return $this;
    }

    protected static function booted(): void
    {
        static::saved(static function (Membership $membership): void {
            TenantContext::forgetMembershipPermissions($membership->tenant_id, $membership->id);
        });

        static::deleted(static function (Membership $membership): void {
            TenantContext::forgetMembershipPermissions($membership->tenant_id, $membership->id);
        });
    }

    /**
     * Memberships are not Authenticatable models, so Spatie cannot infer a
     * guard from the auth provider list. R1 uses the single `web` guard.
     */
    protected function getDefaultGuardName(): string
    {
        return 'web';
    }

    /**
     * @return Collection<int, string>
     */
    protected function getGuardNames(): Collection
    {
        return collect(['web']);
    }
}
