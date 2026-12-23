<?php

namespace Database\Factories;

use App\Enums\CostAllocation;
use App\Enums\CostRecurrence;
use App\Enums\CostScope;
use App\Enums\PropertyCostCategory;
use App\Models\Property;
use App\Models\PropertyCost;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PropertyCost> */
class PropertyCostFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'name' => 'Cleaning supplies',
            'category' => PropertyCostCategory::Supplies->value,
            'amount' => '300.00',
            'recurrence' => CostRecurrence::Once,
            'starts_on' => '2027-05-01',
            'scope' => CostScope::AllUnits,
            'allocation' => CostAllocation::Equally,
        ];
    }

    public function monthly(): static
    {
        return $this->state(['recurrence' => CostRecurrence::Monthly]);
    }

    public function chosenUnits(): static
    {
        return $this->state(['scope' => CostScope::ChosenUnits]);
    }

    public function archived(): static
    {
        return $this->state(['archived_at' => now()]);
    }
}
