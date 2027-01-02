<?php

namespace Database\Factories;

use App\Models\ChargeItem;
use App\Models\RatePlan;
use App\Models\RatePlanPart;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RatePlanPart>
 */
class RatePlanPartFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'rate_plan_id' => RatePlan::factory()->package(),
            'charge_item_id' => fn (array $attributes) => ChargeItem::factory()->create([
                'property_id' => RatePlan::query()->findOrFail((int) $attributes['rate_plan_id'])->property_id,
            ])->id,
            'name' => 'Other tours',
            'single_supplement_amount' => '0.00',
            'position' => 0,
        ];
    }
}
