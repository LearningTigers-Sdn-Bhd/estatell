<?php

namespace Database\Factories;

use App\Models\PackagePrice;
use App\Models\PackagePriceChildAmount;
use App\Models\PropertyAgeGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PackagePriceChildAmount>
 */
class PackagePriceChildAmountFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'package_price_id' => PackagePrice::factory(),
            'property_age_group_id' => PropertyAgeGroup::factory(),
            'amount' => '100.00',
        ];
    }
}
