<?php

namespace Database\Factories;

use App\Models\Property;
use App\Models\PropertyEmailSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PropertyEmailSetting>
 */
class PropertyEmailSettingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'sender_name' => 'Front desk at '.fake()->company(),
            'reply_to' => fake()->safeEmail(),
        ];
    }
}
