<?php

namespace Database\Factories;

use App\Enums\PackageStayRole;
use App\Models\PackageStay;
use App\Models\Reservation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PackageStay>
 */
class PackageStayFactory extends Factory
{
    /**
     * The seller's own row by default.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'package_group_id' => (string) Str::uuid(),
            'reservation_id' => Reservation::factory(),
            'property_id' => fn (array $attributes) => Reservation::query()->whereKey($attributes['reservation_id'])->value('property_id'),
            'selling_reservation_id' => fn (array $attributes) => $attributes['reservation_id'],
            'selling_property_id' => fn (array $attributes) => $attributes['property_id'],
            'role' => PackageStayRole::Seller,
            'leg_order' => 1,
        ];
    }
}
