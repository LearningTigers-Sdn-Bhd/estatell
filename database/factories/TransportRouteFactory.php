<?php

namespace Database\Factories;

use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Models\Property;
use App\Models\TransportRoute;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A boat route by default.
 *
 * @extends Factory<TransportRoute>
 */
class TransportRouteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = 'Jetty '.fake()->unique()->numberBetween(1, 99999);

        return [
            'property_id' => Property::factory(),
            'mode' => TransportMode::Boat,
            'name' => $name,
            'place' => $name,
            'minutes' => null,
            'active' => true,
        ];
    }

    /** A two-way road route with no prices. */
    public function road(): static
    {
        return $this->state(fn (array $attributes) => [
            'mode' => TransportMode::Road,
            'name' => 'Route '.fake()->unique()->numberBetween(1000, 99999),
            'place' => 'Sandakan Airport',
            'minutes' => 40,
        ]);
    }

    /** A road route that runs one way only, as an unmerged route does until step 11. */
    public function oneWay(TransportDirection $direction): static
    {
        return $this->road()->state(fn (array $attributes) => ['direction' => $direction]);
    }
}
