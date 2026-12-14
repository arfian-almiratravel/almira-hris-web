<?php

namespace App\Domain\Approval;

use App\Domain\Approval\Exceptions\DelegationConflictException;
use App\Models\Delegation;
use App\Models\Membership;
use App\Models\TenantContext;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Delegation domain guard (A04).
 *
 * R1 has no delegation CRUD UI, but the invariant must still be enforced by
 * one transactional service before any future UI/T06 action can write rows:
 *  - one active delegation per delegator + feature;
 *  - no self delegation;
 *  - delegate (and delegator) must be active in the same tenant;
 *  - feature is one of the approved R1 features;
 *  - ends_at must be after starts_at.
 */
final class DelegationService
{
    /** @var list<string> */
    public const FEATURES = ['leave', 'attendance_correction'];

    public function create(
        Membership $delegator,
        Membership $delegate,
        string $feature,
        CarbonInterface $startsAt,
        CarbonInterface $endsAt,
    ): Delegation {
        $this->assertTenantContext($delegator->tenant_id);

        if ($delegator->tenant_id !== $delegate->tenant_id) {
            throw new DelegationConflictException('Delegator dan delegate harus berada pada tenant yang sama.');
        }

        if (! in_array($feature, self::FEATURES, true)) {
            throw new DelegationConflictException('Fitur delegasi tidak valid.');
        }

        if ($delegator->id === $delegate->id) {
            throw new DelegationConflictException('Self-delegation tidak diizinkan.');
        }

        $start = Carbon::instance($startsAt)->utc();
        $end = Carbon::instance($endsAt)->utc();

        if ($end->lessThanOrEqualTo($start)) {
            throw new DelegationConflictException('Akhir delegasi harus setelah awal delegasi.');
        }

        return DB::transaction(function () use ($delegator, $delegate, $feature, $start, $end): Delegation {
            $currentDelegator = Membership::query()
                ->forTenant($delegator->tenant_id)
                ->whereKey($delegator->id)
                ->first();

            $currentDelegate = Membership::query()
                ->forTenant($delegator->tenant_id)
                ->whereKey($delegate->id)
                ->first();

            if (! $currentDelegator instanceof Membership
                || ! $currentDelegate instanceof Membership
                || ! $currentDelegator->isActive()
                || ! $currentDelegate->isActive()) {
                throw new DelegationConflictException('Delegator dan delegate harus membership aktif.');
            }

            $existing = Delegation::query()
                ->forTenant($delegator->tenant_id)
                ->where('delegator_membership_id', $currentDelegator->id)
                ->where('feature', $feature)
                ->lockForUpdate()
                ->get();

            $now = now();

            foreach ($existing as $delegation) {
                if ($delegation->status === Delegation::STATUS_ACTIVE
                    && $delegation->ends_at->lessThan($now)) {
                    $delegation->forceFill(['status' => Delegation::STATUS_EXPIRED])->save();
                }
            }

            $hasActive = $existing->contains(
                static fn (Delegation $delegation): bool => $delegation->status === Delegation::STATUS_ACTIVE,
            );

            if ($hasActive) {
                throw new DelegationConflictException('Sudah ada delegasi aktif untuk delegator dan fitur ini.');
            }

            $delegation = new Delegation;
            $delegation->forceFill([
                'tenant_id' => $currentDelegator->tenant_id,
                'delegator_membership_id' => $currentDelegator->id,
                'delegate_membership_id' => $currentDelegate->id,
                'feature' => $feature,
                'starts_at' => $start,
                'ends_at' => $end,
                'status' => Delegation::STATUS_ACTIVE,
            ]);
            $delegation->save();

            return $delegation;
        });
    }

    public function revoke(Delegation $delegation, Membership $actor): Delegation
    {
        $this->assertTenantContext($delegation->tenant_id);

        if (! $actor->isActive()) {
            throw new DelegationConflictException('Membership aktor tidak aktif.');
        }

        $allowed = $actor->id === $delegation->delegator_membership_id
            || TenantContext::can($actor, 'approval.cancel.recovery');

        if (! $allowed) {
            throw new DelegationConflictException('Hanya delegator atau Admin/HR yang dapat mencabut delegasi.');
        }

        return DB::transaction(function () use ($delegation): Delegation {
            $locked = Delegation::query()
                ->forTenant($delegation->tenant_id)
                ->whereKey($delegation->id)
                ->lockForUpdate()
                ->first();

            if (! $locked instanceof Delegation) {
                throw new DelegationConflictException('Delegasi tidak ditemukan pada tenant ini.');
            }

            if ($locked->status !== Delegation::STATUS_REVOKED) {
                $locked->forceFill(['status' => Delegation::STATUS_REVOKED])->save();
            }

            return $locked;
        });
    }

    private function assertTenantContext(string $tenantId): void
    {
        if (TenantContext::tenantId() !== $tenantId) {
            throw new LogicException('Delegation service requires the trusted tenant context.');
        }
    }
}
