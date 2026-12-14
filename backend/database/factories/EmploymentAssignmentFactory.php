<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\EmploymentAssignment;
use App\Models\JobPosition;
use App\Models\OrgUnit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmploymentAssignment>
 */
class EmploymentAssignmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'tenant_id' => fn (array $attributes): string => (string) Employee::query()
                ->whereKey($attributes['employee_id'])
                ->value('tenant_id'),
            'org_unit_id' => fn (array $attributes) => OrgUnit::factory()
                ->create(['tenant_id' => $attributes['tenant_id']])->id,
            'job_position_id' => fn (array $attributes) => JobPosition::factory()
                ->create(['tenant_id' => $attributes['tenant_id']])->id,
            'job_level_id' => null,
            'grade_id' => null,
            'manager_employee_id' => null,
            'effective_from' => now()->subYear()->toDateString(),
            'effective_to' => null,
        ];
    }
}
