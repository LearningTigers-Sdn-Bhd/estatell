<?php

namespace App\Data\Packages;

use Spatie\LaravelData\Data;

/**
 * One suggested stay of a package on the New package booking page. An estatell stay has `propertyId`, its lodge name
 * and the room types its plan sells there; a third-party stay has `hotelName` only.
 */
class PackageBookingLegOptionData extends Data
{
    /**
     * @param  list<array{value: string, label: string}>  $roomTypes
     */
    public function __construct(
        public ?int $propertyId,
        public string $name,
        public bool $isSeller,
        public int $defaultNights,
        public ?int $ratePlanId,
        public array $roomTypes,
    ) {}
}
