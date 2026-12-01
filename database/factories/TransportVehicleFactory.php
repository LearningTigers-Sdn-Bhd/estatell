<?php

namespace Database\Factories;

use App\Enums\TransportMode;
use App\Models\Property;
use App\Models\TransportVehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TransportVehicle>
 */
class TransportVehicleFactory extends Factory
{
    /**
     * A boat by default; `road()` makes a van.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'mode' => TransportMode::Boat,
            'name' => 'SA'.fake()->unique()->numberBetween(10000, 99999),
            'registration' => null,
            'active' => true,
        ];
    }

    public function boat(): static
    {
        return $this->state(['mode' => TransportMode::Boat]);
    }

    public function road(): static
    {
        return $this->state(fn (): array => [
            'mode' => TransportMode::Road,
            'name' => 'Van '.fake()->unique()->numberBetween(1, 99999),
            'seats' => 10,
        ]);
    }
}
