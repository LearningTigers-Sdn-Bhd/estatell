<?php

namespace Database\Factories;

use App\Models\Room;
use App\Models\RoomOwnerContract;
use App\Models\UnitOwner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoomOwnerContract>
 */
class RoomOwnerContractFactory extends Factory
{
    /**
     * An open ownership of a new room by a new unit owner of the same property, from 2026-01-01.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'room_id' => Room::factory(),
            'property_id' => fn (array $attributes): int => (int) Room::query()->whereKey($attributes['room_id'])->value('property_id'),
            'unit_owner_id' => fn (array $attributes): int => UnitOwner::factory()->create(['property_id' => $attributes['property_id']])->id,
            'starts_on' => '2026-01-01',
            'ends_on' => null,
            'owner_share_percent' => '70.00',
        ];
    }

    public function endingOn(string $date): static
    {
        return $this->state(fn (): array => ['ends_on' => $date]);
    }
}
