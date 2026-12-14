<?php

namespace Tests\Feature\Authorization\Support;

use App\Models\Employee;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Synthetic queue job used to prove that queued work without a tenant context
 * sees zero domain rows, and that runForTenant() scopes the job correctly.
 */
final class CountEmployeesJob implements ShouldQueue
{
    use Dispatchable;

    public static int $seen = -1;

    public function handle(): void
    {
        self::$seen = Employee::query()->count();
    }
}
