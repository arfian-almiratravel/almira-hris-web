<?php

namespace App\Domain\Leave;

use App\Models\Employee;
use App\Models\LeaveAccount;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;

/**
 * Creates/locates the account for an employee/policy/period.
 *
 * Default grant is applied when the account is first opened. The unique
 * `(tenant, employee, policy, period)` key makes concurrent creation safe; a
 * losing insert re-reads the winner.
 */
final class LeaveAccountService
{
    public function ensure(Employee $employee, LeavePolicy $policy, string $date): LeaveAccount
    {
        $this->assertTenant($employee);
        $period = $this->periodFor($policy, $employee, $date);

        $existing = $this->find($employee->id, $policy->id, $date);

        if ($existing instanceof LeaveAccount) {
            return $existing;
        }

        $opening = $policy->isUnlimited() ? '0.00' : (string) $policy->default_grant;

        try {
            $account = new LeaveAccount;
            $account->forceFill([
                'tenant_id' => $employee->tenant_id,
                'employee_id' => $employee->id,
                'leave_policy_id' => $policy->id,
                'period_start' => $period['start'],
                'period_end' => $period['end'],
                'unit' => $policy->unit,
                'opening_balance' => $opening,
                'balance_cache' => $opening,
            ])->save();

            return $account;
        } catch (QueryException $exception) {
            $winner = $this->find($employee->id, $policy->id, $date);

            if ($winner instanceof LeaveAccount) {
                return $winner;
            }

            throw $exception;
        }
    }

    public function find(string $employeeId, string $policyId, string $date): ?LeaveAccount
    {
        $account = LeaveAccount::query()
            ->where('employee_id', $employeeId)
            ->where('leave_policy_id', $policyId)
            ->where('period_start', '<=', $date)
            ->where('period_end', '>=', $date)
            ->first();

        return $account instanceof LeaveAccount ? $account : null;
    }

    /**
     * @return array{start: string, end: string}
     */
    public function periodFor(LeavePolicy $policy, Employee $employee, string $date): array
    {
        $day = CarbonImmutable::parse($date, TenantContext::timezone());

        if ($policy->balance_type === LeavePolicy::BALANCE_ANNIVERSARY) {
            $join = $employee->join_date;

            if ($join !== null) {
                $start = CarbonImmutable::createFromFormat(
                    '!Y-m-d',
                    sprintf('%d-%s', (int) $day->format('Y'), $join->format('m-d')),
                );

                if (! $start instanceof CarbonImmutable) {
                    $start = $day->startOfYear();
                } elseif ($start->greaterThan($day)) {
                    $start = $start->subYear();
                }
            } else {
                $start = $day->startOfYear();
            }
        } else {
            $start = $day->startOfYear();
        }

        return [
            'start' => $start->toDateString(),
            'end' => $start->addYear()->subDay()->toDateString(),
        ];
    }

    public function forRequest(LeaveRequest $request): ?LeaveAccount
    {
        $account = LeaveAccount::query()->whereKey($request->leave_account_id)->first();

        return $account instanceof LeaveAccount ? $account : null;
    }

    private function assertTenant(Employee $employee): void
    {
        if (! TenantContext::hasTenant() || $employee->tenant_id !== TenantContext::tenantId()) {
            throw new \InvalidArgumentException('Karyawan tidak berada pada tenant aktif.');
        }
    }
}
