<?php

namespace Database\Factories;

use App\Enums\UnitOwnerLinkStatus;
use App\Models\UnitOwner;
use App\Models\UnitOwnerUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UnitOwnerUser>
 */
class UnitOwnerUserFactory extends Factory
{
    /**
     * An Active link of a new unit owner login.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'unit_owner_id' => UnitOwner::factory(),
            'property_id' => fn (array $attributes): int => (int) UnitOwner::query()->whereKey($attributes['unit_owner_id'])->value('property_id'),
            'user_id' => User::factory()->unitOwner(),
            'status' => UnitOwnerLinkStatus::Active,
            'accepted_at' => now(),
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (): array => [
            'status' => UnitOwnerLinkStatus::Pending,
            'accepted_at' => null,
            'last_sent_at' => now(),
        ]);
    }

    public function revoked(): static
    {
        return $this->state(fn (): array => [
            'status' => UnitOwnerLinkStatus::Revoked,
            'revoked_at' => now(),
        ]);
    }
}
