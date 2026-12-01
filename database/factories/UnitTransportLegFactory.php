<?php

namespace Database\Factories;

use App\Enums\TransportChargeType;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Models\Property;
use App\Models\ReservationUnit;
use App\Models\TransportDeparture;
use App\Models\TransportRoute;
use App\Models\UnitTransportLeg;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A scheduled Boat in leg by default; `road()` is a shared Transfer in. Tests pass `property_id`,
 * `reservation_unit_id` and the route or departure of the same property.
 *
 * @extends Factory<UnitTransportLeg>
 */
class UnitTransportLegFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'reservation_unit_id' => ReservationUnit::factory(),
            'mode' => TransportMode::Boat,
            'direction' => TransportDirection::In,
            'charge_type' => TransportChargeType::PerPerson,
            'transport_departure_id' => TransportDeparture::factory(),
            'note' => null,
        ];
    }

    public function boat(): static
    {
        return $this;
    }

    public function out(): static
    {
        return $this->state(fn (array $attributes) => ['direction' => TransportDirection::Out]);
    }

    /** A charter: no departure. Tests pass the boat route, or leave it empty for "staff pick the route". */
    public function charter(): static
    {
        return $this->state(fn (array $attributes) => ['charge_type' => TransportChargeType::Private, 'transport_departure_id' => null]);
    }

    public function own(): static
    {
        return $this->state(fn (array $attributes) => ['charge_type' => TransportChargeType::Own, 'transport_departure_id' => null]);
    }

    /** A shared Transfer in at 10:30. */
    public function road(): static
    {
        return $this->state(fn (array $attributes) => [
            'mode' => TransportMode::Road,
            'transport_departure_id' => null,
            'transport_route_id' => TransportRoute::factory()->road(),
            'pickup_time' => '10:30',
            'flight_number' => null,
        ]);
    }
}
