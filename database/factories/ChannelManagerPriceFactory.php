<?php

namespace Database\Factories;

use App\Models\ChannelManagerPrice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChannelManagerPrice>
 */
class ChannelManagerPriceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => null,
            'effective_from' => '2026-01-01',
            'monthly_fee' => '99.00',
            'included_rooms' => null,
            'extra_room_fee' => '0.00',
            'booking_percent' => '0.00',
        ];
    }
}
