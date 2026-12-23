<?php

namespace Database\Factories;

use App\Models\DynamicRateSetting;
use App\Models\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DynamicRateSetting>
 */
class DynamicRateSettingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'enabled' => true,
        ];
    }
}
