<?php

namespace Database\Factories;

use App\Enums\BoatMode;
use App\Enums\TransportDirection;
use App\Models\BoatDeparture;
use App\Models\Property;
use App\Models\ReservationUnit;
use App\Models\UnitBoatTrip;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A scheduled Boat in trip by default. Tests pass `property_id` and `reservation_unit_id` of the same property.
 *
 * @extends Factory<UnitBoatTrip>
 */
class UnitBoatTripFactory extends Factory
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
            'reservation_unit_id' => ReservationUnit::factory(),
            'direction' => TransportDirection::In,
            'charge_type' => BoatMode::Scheduled,
            'transport_departure_id' => BoatDeparture::factory(),
            'note' => null,
        ];
    }

    public function out(): static
    {
        return $this->state(fn (array $attributes) => ['direction' => TransportDirection::Out]);
    }

    public function charter(): static
    {
        return $this->state(fn (array $attributes) => ['charge_type' => BoatMode::Charter, 'transport_departure_id' => null]);
    }

    public function own(): static
    {
        return $this->state(fn (array $attributes) => ['charge_type' => BoatMode::Own, 'transport_departure_id' => null]);
    }
}
