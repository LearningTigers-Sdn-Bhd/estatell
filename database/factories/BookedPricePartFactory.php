<?php

namespace Database\Factories;

use App\Models\BookedPricePart;
use App\Models\ChargeItem;
use App\Models\UnitNight;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BookedPricePart>
 */
class BookedPricePartFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'unit_night_id' => UnitNight::factory(),
            'charge_item_id' => ChargeItem::factory(),
            'name' => 'Other tours',
            'amount' => '50.00',
            'of_amount' => '100.00',
            'position' => 0,
        ];
    }
}
