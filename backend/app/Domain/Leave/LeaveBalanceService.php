<?php

namespace App\Domain\Leave;

use App\Models\Employee;
use App\Models\LeaveAccount;
use App\Models\LeaveLedger;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Server-side balance calculation (A07, AC-P06-3/6).
 *
 * The ledger is authoritative: `ledger_balance = opening + SUM(delta)`.
 * Pending requests (submitted/awaiting) reduce `available_to_request` but are
 * not in the ledger until approval. Unlimited policies never show a fake zero
 * balance; usage is still read from the ledger.
 */
final class LeaveBalanceService
{
    /**
     * @return list<array<string, mixed>>
     */
    public function balancesFor(?string $employeeId): array
    {
        if ($employeeId === null || $employeeId === '') {
            return [];
        }

        $accounts = LeaveAccount::query()
            ->with('policy')
            ->where('employee_id', $employeeId)
            ->orderByDesc('period_start')
            ->get();

        return $accounts
            ->map(fn (LeaveAccount $account): array => $this->forAccount($account))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function forAccount(LeaveAccount $account): array
    {
        $policy = $account->policy;
        $unlimited = $policy->isUnlimited();

        $opening = LeaveQuantity::toMinor($account->opening_balance);
        $ledger = $this->ledgerMinor($account);
        $used = $this->usedMinor($account);
        $pending = $this->pendingMinor($account);

        return [
            'policy' => $this->policyShape($policy),
            'period' => [
                'start_date' => $account->period_start->toDateString(),
                'end_date' => $account->period_end->toDateString(),
            ],
            'opening_balance' => LeaveQuantity::fromMinor($opening),
            'used' => LeaveQuantity::fromMinor($used),
            'pending_quantity' => LeaveQuantity::fromMinor($pending),
            'ledger_balance' => LeaveQuantity::fromMinor($ledger),
            'available_to_request' => $unlimited
                ? null
                : LeaveQuantity::fromMinor($ledger - $pending),
            'unlimited' => $unlimited,
            'last_updated' => $account->updated_at->format('d-m-Y H:i'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function forRequest(LeaveRequest $request): ?array
    {
        $account = LeaveAccount::query()->whereKey($request->leave_account_id)->first();

        if (! $account instanceof LeaveAccount) {
            return null;
        }

        return $this->forAccount($account);
    }

    public function ledgerMinor(LeaveAccount $account): int
    {
        $sum = LeaveLedger::query()
            ->where('leave_account_id', $account->id)
            ->sum('delta');

        return LeaveQuantity::toMinor($account->opening_balance)
            + LeaveQuantity::toMinor((string) $sum);
    }

    public function usedMinor(LeaveAccount $account): int
    {
        $sum = LeaveLedger::query()
            ->where('leave_account_id', $account->id)
            ->where('delta', '<', 0)
            ->sum('delta');

        return abs(LeaveQuantity::toMinor((string) $sum));
    }

    public function pendingMinor(LeaveAccount $account): int
    {
        $sum = LeaveRequest::query()
            ->where('leave_account_id', $account->id)
            ->whereIn('status', [LeaveRequest::STATUS_SUBMITTED, LeaveRequest::STATUS_AWAITING])
            ->sum('quantity');

        return LeaveQuantity::toMinor((string) $sum);
    }

    public function availableMinor(LeaveAccount $account): int
    {
        return $this->ledgerMinor($account) - $this->pendingMinor($account);
    }

    /**
     * @throws ValidationException
     */
    public function assertSufficient(LeaveAccount $account, LeavePolicy $policy, int $requestedMinor): void
    {
        if ($policy->isUnlimited() || $policy->allow_negative) {
            return;
        }

        $available = $this->availableMinor($account);

        if ($requestedMinor > $available) {
            throw ValidationException::withMessages([
                'balance' => [sprintf(
                    'Saldo cuti tidak mencukupi untuk %s hari. Sisa yang dapat diajukan: %s hari.',
                    LeaveQuantity::human($requestedMinor),
                    LeaveQuantity::human(max(0, $available)),
                )],
            ]);
        }
    }

    /**
     * Recompute the cache column from the ledger. Must run in the writing
     * transaction; the ledger remains the source of truth if this is skipped.
     */
    public function reconcile(LeaveAccount $account): LeaveAccount
    {
        $balance = $this->ledgerMinor($account);

        $account->forceFill([
            'balance_cache' => LeaveQuantity::fromMinor($balance),
        ])->save();

        return $account;
    }

    /**
     * @return array<string, mixed>
     */
    public function policyShape(?LeavePolicy $policy): array
    {
        if (! $policy instanceof LeavePolicy) {
            return [
                'id' => null,
                'code' => '—',
                'name' => 'Kebijakan cuti',
                'unit' => 'day',
                'balance_type' => 'fixed',
                'allow_negative' => false,
            ];
        }

        return [
            'id' => $policy->id,
            'code' => $policy->code,
            'name' => $policy->name,
            'unit' => $policy->unit,
            'balance_type' => $policy->balance_type,
            'allow_negative' => (bool) $policy->allow_negative,
            'allow_half_day' => (bool) $policy->allow_half_day,
            'allow_hour' => (bool) $policy->allow_hour,
            'version' => (int) $policy->version,
            'effective_from' => $policy->effective_from->toDateString(),
            'effective_to' => $policy->effective_to?->toDateString(),
        ];
    }

    /**
     * Bring the cache in line for a known employee (used by tests/maintenance).
     */
    public function reconcileEmployee(string $employeeId): void
    {
        LeaveAccount::query()
            ->where('employee_id', $employeeId)
            ->get()
            ->each(fn (LeaveAccount $account) => $this->reconcile($account));
    }

    /**
     * Debug helper retained for callers that need the raw sum in one place.
     */
    public function rawLedgerSum(LeaveAccount $account): string
    {
        $sum = LeaveLedger::query()
            ->where('leave_account_id', $account->id)
            ->sum('delta');

        return (string) $sum;
    }

    /**
     * Kept public for tests that intentionally inspect a single employee.
     */
    public function balancesForEmployee(Employee $employee): array
    {
        return $this->balancesFor($employee->employeeId());
    }

    /**
     * Ensures a caller opened a real transaction before touching the ledger.
     */
    public function assertTransactional(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Balance mutation must run inside a transaction.');
        }
    }
}
