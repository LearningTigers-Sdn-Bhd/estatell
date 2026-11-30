<?php

namespace Database\Factories;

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
}
