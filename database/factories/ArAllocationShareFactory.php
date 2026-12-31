<?php

namespace Database\Factories;

use App\Models\ArAllocation;
use App\Models\ArAllocationShare;
use App\Models\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ArAllocationShare>
 */
class ArAllocationShareFactory extends Factory
{
    /**
     * Define the model's default state: another property's 100.00 share of an allocation.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ar_allocation_id' => ArAllocation::factory(),
            'property_id' => Property::factory(),
            'amount' => '100.00',
        ];
    }
}
