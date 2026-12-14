<?php

namespace Database\Factories;

use App\Models\JobLevel;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobLevel>
 */
class JobLevelFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'code' => strtoupper(fake()->unique()->bothify('LVL-#')),
            'name' => 'Level '.fake()->numberBetween(1, 5),
            'rank' => fake()->numberBetween(1, 5),
            'archived_at' => null,
        ];
    }
}
