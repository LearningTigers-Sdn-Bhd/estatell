<?php

namespace Database\Factories;

use App\Enums\RemarkKind;
use App\Models\ReservationUnit;
use App\Models\ReservationUnitRemark;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReservationUnitRemark>
 */
class ReservationUnitRemarkFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reservation_unit_id' => ReservationUnit::factory(),
            'property_id' => fn (array $attributes) => ReservationUnit::query()->whereKey($attributes['reservation_unit_id'])->value('property_id'),
            'kind' => RemarkKind::Housekeeping,
            'body' => fake()->sentence(),
        ];
    }
}
