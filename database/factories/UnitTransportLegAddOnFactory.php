<?php

namespace Database\Factories;

use App\Models\UnitAddOn;
use App\Models\UnitTransportLeg;
use App\Models\UnitTransportLegAddOn;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UnitTransportLegAddOn>
 */
class UnitTransportLegAddOnFactory extends Factory
{
    /**
     * Tests pass the leg and add-on of the same unit.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'unit_transport_leg_id' => UnitTransportLeg::factory(),
            'unit_add_on_id' => UnitAddOn::factory(),
        ];
    }
}
