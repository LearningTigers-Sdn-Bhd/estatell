<?php

namespace App\Data\Packages;

use App\Data\Reservations\PackageActivityPickData;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * One stay of a package booking, in itinerary order. An estatell stay has `propertyId` (the selling lodge or a partner
 * lodge) and its `lines` and `activities`. A third-party stay has `propertyId` null and `hotelName`; it is an
 * itinerary row only. See docs/09-packages/04-cross-property-packages.md#booking.
 */
class PackageLegInputData extends Data
{
    /**
     * @param  list<PackageLineInputData>  $lines
     * @param  list<PackageActivityPickData>  $activities
     */
    public function __construct(
        public ?int $propertyId,
        public CarbonImmutable $arrivalDate,
        public CarbonImmutable $departureDate,
        public array $lines = [],
        public array $activities = [],
        public ?string $hotelName = null,
        public ?string $confirmationNumber = null,
        public ?string $notes = null,
    ) {}

    public function isThirdParty(): bool
    {
        return $this->propertyId === null;
    }
}
