<?php

namespace App\Data\UnitOwners;

use App\Models\RoomOwnerContract;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * One ownership as the owner sees it: the unit and the dates.
 */
class OwnerUnitData extends Data
{
    public function __construct(
        public int $roomId,
        public string $roomNumber,
        public string $roomTypeName,
        public string $since,
        public ?string $until,
        public bool $current,
    ) {}

    public static function fromContract(RoomOwnerContract $contract, CarbonImmutable $today): self
    {
        $since = $contract->starts_on->toDateString();
        $until = $contract->ends_on?->toDateString();
        $date = $today->toDateString();

        return new self(
            roomId: $contract->room_id,
            roomNumber: $contract->room->number,
            roomTypeName: $contract->room->roomType->name,
            since: $since,
            until: $until,
            current: $since <= $date && ($until === null || $date <= $until),
        );
    }
}
