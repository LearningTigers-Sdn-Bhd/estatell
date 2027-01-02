<?php

namespace Database\Factories;

use App\Models\PackagePrice;
use App\Models\PackagePricePartAmount;
use App\Models\RatePlanPart;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PackagePricePartAmount>
 */
class PackagePricePartAmountFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'package_price_id' => PackagePrice::factory(),
            'rate_plan_part_id' => RatePlanPart::factory(),
            'property_age_group_id' => null,
            'amount' => '50.00',
        ];
    }
}
