<?php

namespace Database\Factories;

use App\Models\OrgUnit;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrgUnit>
 */
class OrgUnitFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'parent_id' => null,
            'type' => 'department',
            'code' => strtoupper(fake()->unique()->bothify('ORG-###')),
            'name' => fake()->words(2, true),
            'effective_from' => now()->subYear()->toDateString(),
            'effective_to' => null,
            'archived_at' => null,
        ];
    }
}
