<?php

namespace Database\Factories;

use App\Models\Invitation;
use App\Models\Membership;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Invitation>
 */
class InvitationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'membership_id' => Membership::factory()->invited(),
            'tenant_id' => fn (array $attributes): string => (string) Membership::query()
                ->whereKey($attributes['membership_id'])
                ->value('tenant_id'),
            'email' => strtolower(fake()->unique()->bothify('invite-####@example.invalid')),
            'token_hash' => hash('sha256', Str::random(40)),
            'status' => 'invited',
            'expires_at' => now()->addHours(72),
            'accepted_at' => null,
            'invited_by_membership_id' => null,
        ];
    }
}
