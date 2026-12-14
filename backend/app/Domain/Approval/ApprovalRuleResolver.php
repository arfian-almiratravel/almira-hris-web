<?php

namespace App\Domain\Approval;

use App\Domain\Approval\Exceptions\ApprovalRuleMissingException;
use App\Models\ApprovalRule;
use App\Models\TenantContext;

/**
 * Resolves the active rule/version for a feature on a tenant-local date.
 *
 * R1 versions rules; the newest active version effective today wins. A missing
 * rule is a submission blocker, never an implicit auto-approval.
 */
final class ApprovalRuleResolver
{
    public function resolve(string $tenantId, string $feature, ?string $date = null): ApprovalRule
    {
        $today = $date ?? TenantContext::today();

        $rule = ApprovalRule::query()
            ->forTenant($tenantId)
            ->where('feature', $feature)
            ->where('is_active', true)
            ->where('effective_from', '<=', $today)
            ->where(static function ($query) use ($today): void {
                $query->whereNull('effective_to')->orWhere('effective_to', '>=', $today);
            })
            ->orderByDesc('version')
            ->orderByDesc('effective_from')
            ->first();

        if (! $rule instanceof ApprovalRule) {
            throw new ApprovalRuleMissingException;
        }

        return $rule;
    }
}
