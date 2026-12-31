<?php

namespace Database\Factories;

use App\Enums\ChargingUnit;
use App\Enums\TransactionCategory;
use App\Models\ChargeItem;
use App\Models\ExtraBed;
use App\Models\Property;
use App\Models\TransactionCode;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExtraBed>
 */
class ExtraBedFactory extends Factory
{
    /**
     * Three extra beds at 50.00 per night, with their own charge item of the same name.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'name' => 'Extra bed '.fake()->unique()->numberBetween(100, 99999),
            'quantity' => 3,
            'charge_item_id' => fn (array $attributes) => ChargeItem::factory()->create([
                'property_id' => $attributes['property_id'],
                'name' => $attributes['name'],
                'default_amount' => '50.00',
                'charging_unit' => ChargingUnit::PerNight,
                'transaction_code_id' => TransactionCode::factory()->create([
                    'property_id' => $attributes['property_id'],
                    'name' => $attributes['name'],
                    'category' => TransactionCategory::Fee,
                ])->id,
            ])->id,
            'active' => true,
        ];
    }
}
