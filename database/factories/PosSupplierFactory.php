<?php

namespace Database\Factories;

use App\Models\PosSupplier;
use App\Models\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PosSupplier>
 */
class PosSupplierFactory extends Factory
{
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'name' => fake()->unique()->company(),
            'contact_name' => fake()->name(),
            'email' => fake()->safeEmail(),
            'phone' => '+60123456789',
            'notes' => null,
            'active' => true,
        ];
    }
}
