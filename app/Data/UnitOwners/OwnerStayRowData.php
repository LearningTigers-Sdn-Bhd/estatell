<?php

namespace App\Data\UnitOwners;

use App\Data\Shared\BadgeData;
use Spatie\LaravelData\Data;

/**
 * One stay in one of the owner's units: only the nights the owner owns. Never a guest name, contact, reservation code or note. Amount is null unless the property shows amounts.
 */
class OwnerStayRowData extends Data
{
    public function __construct(
        public string $roomNumber,
        public string $roomTypeName,
        public string $firstNight,
        public string $lastNight,
        public int $nights,
        public string $guests,
        public BadgeData $status,
        public ?string $source,
        public ?string $amount,
    ) {}
}
