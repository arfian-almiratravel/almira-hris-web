<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\EmployeePrivate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmployeePrivate>
 */
class EmployeePrivateFactory extends Factory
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
            'birth_date' => now()->subYears(30)->toDateString(),
            'birth_place' => fake()->city(),
            'gender' => fake()->randomElement(['male', 'female']),
            'marital_status' => fake()->randomElement(['single', 'married']),
            'religion' => fake()->randomElement(['islam', 'christian', 'other']),
            'nik_encrypted' => fake()->numerify('################'),
            'npwp_encrypted' => fake()->numerify('###############'),
            'phone' => fake()->phoneNumber(),
            'email' => strtolower(fake()->unique()->bothify('employee-####@example.invalid')),
            'address' => fake()->address(),
            'emergency_contact' => [
                'name' => fake()->name(),
                'phone' => fake()->phoneNumber(),
            ],
        ];
    }
}
