<?php

namespace App\Domain\Employee;

use App\Models\EmploymentAssignment;
use App\Models\TenantContext;

/**
 * Rejects manager assignments that would create a reporting cycle (AC-P04-5).
 * Walks the manager's current chain upward; a cycle is also treated as invalid.
 */
final class ManagerCycleGuard
{
    public static function wouldCycle(?string $employeeId, ?string $managerId): bool
    {
        if ($employeeId === null || $managerId === null || $managerId === '') {
            return false;
        }

        $today = TenantContext::today();
        $cursor = $managerId;
        $seen = [];

        for ($depth = 0; $depth < 50; $depth++) {
            if ($cursor === $employeeId) {
                return true;
            }

            if (isset($seen[$cursor])) {
                return true;
            }

            $seen[$cursor] = true;

            $assignment = EmploymentAssignment::query()
                ->where('employee_id', $cursor)
                ->effectiveOn($today)
                ->orderByDesc('effective_from')
                ->first();

            $next = $assignment?->manager_employee_id;

            if (! is_string($next) || $next === '') {
                return false;
            }

            $cursor = $next;
        }

        return true;
    }
}
