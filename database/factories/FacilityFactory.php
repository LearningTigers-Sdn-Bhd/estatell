<?php

namespace Database\Factories;

use App\Enums\FacilityBookedBy;
use App\Enums\FacilityKind;
use App\Enums\FacilityRateBasis;
use App\Enums\TransactionCategory;
use App\Models\ChargeItem;
use App\Models\Facility;
use App\Models\Property;
use App\Models\TransactionCode;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Facility>
 */
class FacilityFactory extends Factory
{
    /**
     * One hall (booked by item, 1 of it, so a facility) with its own Facility charge item of the same name.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'name' => 'Hall '.fake()->unique()->numberBetween(100, 99999),
            'description' => null,
            'booked_by' => FacilityBookedBy::Item,
            'kind' => fn (array $attributes) => FacilityKind::forBookedBy(
                $attributes['booked_by'] instanceof FacilityBookedBy ? $attributes['booked_by'] : FacilityBookedBy::from($attributes['booked_by']),
            ),
            'capacity' => 1,
            'charge_item_id' => fn (array $attributes) => ChargeItem::factory()->create([
                'property_id' => $attributes['property_id'],
                'name' => $attributes['name'],
                'default_amount' => '1500.00',
                'transaction_code_id' => TransactionCode::factory()->create([
                    'property_id' => $attributes['property_id'],
                    'name' => $attributes['name'],
                    'category' => TransactionCategory::Facility,
                ])->id,
            ])->id,
            'rate_basis' => FacilityRateBasis::Day,
            'position' => 1,
            'active' => true,
        ];
    }

    /** An activity booked by person: 20 places, priced per person. */
    public function byPerson(): static
    {
        return $this->state(fn (array $attributes) => [
            'booked_by' => FacilityBookedBy::Person,
            'capacity' => 20,
            'rate_basis' => FacilityRateBasis::Each,
        ]);
    }

    /** Listed under Activities, whatever it is booked by. */
    public function activity(): static
    {
        return $this->state(fn (array $attributes) => ['kind' => FacilityKind::Activity]);
    }

    /** Listed under Facilities, whatever it is booked by (the public onsen is booked by person). */
    public function facility(): static
    {
        return $this->state(fn (array $attributes) => ['kind' => FacilityKind::Facility]);
    }
}
