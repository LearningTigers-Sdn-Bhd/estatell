<?php

namespace App\Data\UnitOwners;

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
}
