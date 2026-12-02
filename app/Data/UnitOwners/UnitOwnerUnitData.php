<?php

namespace App\Data\UnitOwners;

use App\Models\RoomOwnerContract;
use Spatie\LaravelData\Data;

/**
 * One ownership of a unit owner, for the staff page.
 */
class UnitOwnerUnitData extends Data
{
    public function __construct(
        public int $contractId,
        public int $roomId,
        public string $roomNumber,
        public string $roomTypeName,
        public string $startsOn,
        public ?string $endsOn,
        public string $sharePercent,
    ) {}

    public static function fromModel(RoomOwnerContract $contract): self
    {
        return new self(
            contractId: $contract->id,
            roomId: $contract->room_id,
            roomNumber: $contract->room->number,
            roomTypeName: $contract->room->roomType->name,
            startsOn: $contract->starts_on->toDateString(),
            endsOn: $contract->ends_on?->toDateString(),
            sharePercent: $contract->owner_share_percent,
        );
    }
}
