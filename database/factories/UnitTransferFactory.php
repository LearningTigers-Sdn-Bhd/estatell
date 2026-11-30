<?php

namespace Database\Factories;

use App\Enums\TransferMode;
use App\Enums\TransportDirection;
use App\Models\Property;
use App\Models\ReservationUnit;
use App\Models\TransportRoute;
use App\Models\UnitTransfer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A shared Transfer in by default. Tests pass `property_id`, `reservation_unit_id` and `transfer_route_id` of the same
 * property.
 *
 * @extends Factory<UnitTransfer>
 */
class UnitTransferFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'reservation_unit_id' => ReservationUnit::factory(),
            'direction' => TransportDirection::In,
            'charge_type' => TransferMode::Shared,
            'transport_route_id' => TransportRoute::factory()->road(),
            'pickup_time' => '10:30',
            'flight_number' => null,
            'note' => null,
        ];
    }
}
