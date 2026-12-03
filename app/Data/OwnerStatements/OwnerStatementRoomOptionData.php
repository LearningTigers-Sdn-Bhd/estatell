<?php

namespace App\Data\OwnerStatements;

use App\Enums\SellUnit;
use App\Models\Property;
use App\Models\Room;
use Spatie\LaravelData\Data;

class OwnerStatementRoomOptionData extends Data
{
    public function __construct(
        public int $id,
        public string $number,
        public string $roomTypeName,
    ) {}

    /** @return list<self> */
    public static function forProperty(Property $property): array
    {
        return array_values($property->rooms()->ordered()
            ->whereRelation('roomType', 'sell_unit', SellUnit::Room)
            ->with('roomType')
            ->get()->map(self::fromModel(...))->all());
    }

    public static function fromModel(Room $room): self
    {
        return new self($room->id, $room->number, $room->roomType->name);
    }
}
