<?php

namespace Database\Factories;

use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Models\Property;
use App\Models\TransportDeparture;
use App\Models\TransportRoute;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TransportDeparture>
 */
class TransportDepartureFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'direction' => TransportDirection::In,
            'leaves_at' => '09:00',
            'arrives_at' => '09:45',
            'pickup_point' => 'Kuala Besut jetty',
            // The route of its pick-up point, as CreateBoatDeparture finds or adds it.
            'transport_route_id' => fn (array $attributes): int => TransportRoute::query()->firstOrCreate(
                ['property_id' => $attributes['property_id'], 'mode' => TransportMode::Boat, 'name' => $attributes['pickup_point'] ?? 'Main jetty'],
                ['place' => $attributes['pickup_point'] ?? 'Main jetty', 'active' => true],
            )->id,
            'seats' => 20,
            'charge_item_id' => null,
            'active' => true,
        ];
    }

    public function out(): static
    {
        return $this->state(fn (array $attributes) => ['direction' => TransportDirection::Out]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['active' => false]);
    }
}
