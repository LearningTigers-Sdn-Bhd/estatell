<?php

namespace Database\Factories;

use App\Models\Property;
use App\Models\UnitOwner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UnitOwner>
 */
class UnitOwnerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'name' => fake()->unique()->name(),
            'phone' => null,
            'notes' => null,
        ];
    }

    public function archived(): static
    {
        return $this->state(fn (): array => ['archived_at' => now()]);
    }
}
