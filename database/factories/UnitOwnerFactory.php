<?php

namespace Database\Factories;

use App\Enums\Gender;
use App\Enums\UnitOwnerKind;
use App\Models\Property;
use App\Models\UnitOwner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UnitOwner>
 */
class UnitOwnerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'kind' => UnitOwnerKind::Individual,
            'name' => fake()->unique()->name(),
            'identity_number' => fake()->numerify('############'),
            'gender' => fake()->randomElement(Gender::cases()),
            'phone' => null,
            'email' => null,
            'address' => fake()->address(),
            'notes' => null,
        ];
    }

    public function company(): static
    {
        return $this->state(fn (): array => [
            'kind' => UnitOwnerKind::Company,
            'name' => fake()->unique()->company(),
            'identity_number' => null,
            'gender' => null,
            'email' => fake()->companyEmail(),
            'registration_number' => fake()->numerify('##########'),
            'pic_name' => fake()->name(),
            'pic_identity_number' => fake()->numerify('############'),
            'pic_gender' => fake()->randomElement(Gender::cases()),
            'pic_phone' => fake()->numerify('+60 1# ### ####'),
            'pic_email' => fake()->safeEmail(),
        ]);
    }

    public function archived(): static
    {
        return $this->state(fn (): array => ['archived_at' => now()]);
    }
}
