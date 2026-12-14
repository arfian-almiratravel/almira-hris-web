<?php

namespace Database\Factories;

use App\Models\JobPosition;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobPosition>
 */
class JobPositionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'code' => strtoupper(fake()->unique()->bothify('JOB-###')),
            'name' => fake()->jobTitle(),
            'archived_at' => null,
        ];
    }
}
