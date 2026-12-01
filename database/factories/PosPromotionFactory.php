<?php

namespace Database\Factories;

use App\Enums\PosPromotionKind;
use App\Models\PosPromotion;
use App\Models\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PosPromotion>
 */
class PosPromotionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'pos_outlet_id' => null,
            'name' => fake()->words(3, true),
            'kind' => PosPromotionKind::SpendThreshold,
            'code' => null,
            'discount_type' => 'percent',
            'discount_value' => '10.00',
            'min_spend' => '50.00',
            'buy_quantity' => null,
            'get_quantity' => null,
            'target_type' => 'all',
            'target_ids' => null,
            'days_of_week' => null,
            'start_time' => null,
            'end_time' => null,
            'starts_at' => null,
            'ends_at' => null,
            'usage_limit' => null,
            'usage_count' => 0,
            'priority' => 10,
            'active' => true,
        ];
    }
}
