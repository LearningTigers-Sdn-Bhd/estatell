<?php

namespace App\Data\UnitOwners;

use App\Enums\SellUnit;
use App\Models\Property;
use App\Models\Room;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * A room staff can give to a unit owner: active, sold by room, with no current owner.
 */
class UnitOwnerRoomOptionData extends Data
{
    public function __construct(
        public int $id,
        public string $number,
        public string $roomTypeName,
    ) {}

    /** @return list<self> */
    public static function forProperty(Property $property, CarbonImmutable $today): array
    {
        return array_values($property->rooms()->active()->ordered()
            ->whereRelation('roomType', 'sell_unit', SellUnit::Room)
            ->whereDoesntHave('ownerContracts', fn ($contracts) => $contracts->where('property_id', $property->id)->current($today))
            ->with('roomType')
            ->get()
            ->map(self::fromModel(...))
            ->all());
    }

    public static function fromModel(Room $room): self
    {
        return new self($room->id, $room->number, $room->roomType->name);
    }
}
