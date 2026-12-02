<?php

namespace App\Data\UnitOwners;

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
    ) {}
}
