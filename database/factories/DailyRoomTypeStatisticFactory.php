<?php

namespace Database\Factories;

use App\Models\DailyRoomTypeStatistic;
use App\Models\Property;
use App\Models\RoomType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DailyRoomTypeStatistic>
 */
class DailyRoomTypeStatisticFactory extends Factory
{
    /**
     * Define the model's default state: ten units on sale, four sold.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'business_date' => '2026-11-02',
            'room_type_id' => fn (array $attributes): int => RoomType::factory()->create(['property_id' => $attributes['property_id']])->id,
            'available' => 10,
            'sold' => 4,
        ];
    }
}
