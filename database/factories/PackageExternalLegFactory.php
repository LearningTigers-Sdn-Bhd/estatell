<?php

namespace Database\Factories;

use App\Models\PackageExternalLeg;
use App\Models\Reservation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PackageExternalLeg>
 */
class PackageExternalLegFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'selling_reservation_id' => Reservation::factory(),
            'property_id' => fn (array $attributes) => Reservation::query()->whereKey($attributes['selling_reservation_id'])->value('property_id'),
            'leg_order' => 1,
            'hotel_name' => 'Kota Kinabalu city hotel',
            'arrival_date' => '2026-10-19',
            'departure_date' => '2026-10-20',
            'confirmation_number' => null,
            'notes' => null,
        ];
    }
}
