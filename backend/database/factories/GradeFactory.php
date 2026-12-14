<?php

namespace Database\Factories;

use App\Models\Grade;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Grade>
 */
class GradeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'code' => strtoupper(fake()->unique()->bothify('GRD-#')),
            'name' => 'Grade '.fake()->numberBetween(1, 5),
            'archived_at' => null,
        ];
    }
}
