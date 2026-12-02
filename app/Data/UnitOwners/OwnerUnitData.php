<?php

namespace App\Data\UnitOwners;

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
}
