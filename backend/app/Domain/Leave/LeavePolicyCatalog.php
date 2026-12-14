<?php

namespace App\Domain\Leave;

use App\Models\LeavePolicy;
use App\Models\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Resolves the effective leave policy version for a tenant-local date.
 *
 * A policy is never edited in place: a change inserts a new version row, so
 * requests keep the exact policy id/version they were created with.
 */
final class LeavePolicyCatalog
{
    /**
     * Latest effective version per policy code for the given date.
     *
     * @return Collection<int, LeavePolicy>
     */
    public function activePolicies(?string $date = null): Collection
    {
        $date ??= TenantContext::today();

        $policies = LeavePolicy::query()
            ->effectiveOn($date)
            ->notArchived()
            ->orderBy('code')
            ->orderByDesc('version')
            ->get();

        return $policies
            ->unique(static fn (LeavePolicy $policy): string => $policy->code)
            ->values();
    }

    public function resolve(string $policyId, string $date): LeavePolicy
    {
        $policy = LeavePolicy::query()->whereKey($policyId)->first();

        if (! $policy instanceof LeavePolicy || ! $policy->isEffectiveOn($date)) {
            throw new \InvalidArgumentException('Kebijakan cuti tidak aktif untuk tanggal yang dipilih.');
        }

        return $policy;
    }

    public function find(string $policyId): ?LeavePolicy
    {
        $policy = LeavePolicy::query()->whereKey($policyId)->first();

        return $policy instanceof LeavePolicy ? $policy : null;
    }

    /**
     * @return list<array{id: string, label: string, unit: string, allow_negative: bool}>
     */
    public function options(?string $date = null): array
    {
        return $this->activePolicies($date)
            ->map(static fn (LeavePolicy $policy): array => [
                'id' => $policy->id,
                'label' => $policy->name,
                'unit' => $policy->unit,
                'allow_negative' => (bool) $policy->allow_negative,
            ])
            ->values()
            ->all();
    }

    public function assertDurationAllowed(LeavePolicy $policy, string $durationType): void
    {
        $allowed = match ($durationType) {
            'full_day' => true,
            'half_day' => (bool) $policy->allow_half_day,
            'hour' => (bool) $policy->allow_hour,
            default => false,
        };

        if (! $allowed) {
            throw new \InvalidArgumentException('Tipe durasi tidak diizinkan oleh kebijakan cuti ini.');
        }

        if ($policy->unit !== LeavePolicy::UNIT_DAY) {
            throw new \InvalidArgumentException('Unit kebijakan cuti belum didukung.');
        }
    }

    /**
     * @return Builder<LeavePolicy>
     */
    public function query(): Builder
    {
        return LeavePolicy::query();
    }
}
