<?php

namespace Database\Factories;

use App\Models\RatePlan;
use App\Models\RatePlanPackageLeg;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RatePlanPackageLeg>
 */
class RatePlanPackageLegFactory extends Factory
{
    /**
     * The selling lodge's own leg by default.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'rate_plan_id' => RatePlan::factory()->package(),
            'property_id' => fn (array $attributes) => RatePlan::query()->whereKey($attributes['rate_plan_id'])->value('property_id'),
            'leg_order' => 1,
            'leg_property_id' => fn (array $attributes) => $attributes['property_id'],
            'partner_rate_plan_id' => null,
            'default_nights' => 2,
            'third_party_name' => null,
        ];
    }

    /** A third-party hotel leg. */
    public function thirdParty(string $name = 'Kota Kinabalu city hotel'): static
    {
        return $this->state(fn (array $attributes) => ['leg_property_id' => null, 'partner_rate_plan_id' => null, 'third_party_name' => $name]);
    }
}
