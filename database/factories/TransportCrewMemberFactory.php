<?php

namespace Database\Factories;

use App\Models\Property;
use App\Models\TransportCrewMember;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TransportCrewMember>
 */
class TransportCrewMemberFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'name' => fake()->unique()->firstName(),
            'phone' => null,
            'works_for' => null,
            'active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['active' => false]);
    }

    /** A driver: a name with a number, so it never meets a fixed crew name in a test. */
    public function driver(): static
    {
        return $this->state(fn (): array => ['name' => fake()->unique()->firstName().' '.fake()->numberBetween(1, 999)]);
    }
}
