<?php

namespace Database\Factories;

use App\Models\ExtraBed;
use App\Models\ReservationUnit;
use App\Models\UnitExtraBed;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UnitExtraBed>
 */
class UnitExtraBedFactory extends Factory
{
    /**
     * A free bed for the whole stay of the unit. It writes no charge rows; `AssignExtraBed` does.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $unit = fn (array $attributes): ReservationUnit => ReservationUnit::query()->findOrFail((int) $attributes['reservation_unit_id']);

        return [
            'reservation_unit_id' => ReservationUnit::factory(),
            'extra_bed_id' => fn (array $attributes): int => ExtraBed::factory()->create(['property_id' => $unit($attributes)->property_id])->id,
            'starts_on' => fn (array $attributes): string => $unit($attributes)->arrival_date->toDateString(),
            'ends_on' => fn (array $attributes): string => $unit($attributes)->departure_date->toDateString(),
            'unit_amount' => '0.00',
        ];
    }
}
