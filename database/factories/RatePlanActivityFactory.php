<?php

namespace Database\Factories;

use App\Models\Facility;
use App\Models\RatePlan;
use App\Models\RatePlanActivity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RatePlanActivity>
 */
class RatePlanActivityFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'rate_plan_id' => RatePlan::factory(),
            'property_id' => fn (array $attributes) => RatePlan::query()->whereKey($attributes['rate_plan_id'])->value('property_id'),
            'facility_id' => fn (array $attributes) => Facility::factory()->create(['property_id' => $attributes['property_id']])->id,
            'facility_session_id' => null,
            'day_offset' => 0,
            'is_default_selected' => true,
            'position' => 0,
        ];
    }
}
