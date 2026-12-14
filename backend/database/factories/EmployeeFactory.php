<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'employee_number' => strtoupper(fake()->unique()->bothify('EMP-####')),
            'full_name' => fake()->name(),
            'status' => 'active',
            'join_date' => now()->subYears(2)->toDateString(),
            'end_date' => null,
            'version' => 1,
        ];
    }

    public function terminated(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'terminated',
            'end_date' => now()->toDateString(),
        ]);
    }
}
