<?php

namespace App\Data\Packages;

use App\Data\Reservations\PackageActivityPickData;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * One stay of a trip, in date order. An estatell stay has `propertyId` and its `lines` and `activities`. With
 * `ratePlanId` it is a paid stay on that plan of its lodge (a room rate or a package); without, it is the package's
 * seller or partner stay. A paid stay's `overrideTotal` is its changed total for all its rooms and beds, with
 * `overrideReason`; it is shared equally over them. A third-party stay has `propertyId` null and `hotelName`; it is an itinerary row only. See docs/09-packages/04-cross-property-packages.md#booking.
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
        public ?int $ratePlanId = null,
        public ?string $overrideTotal = null,
        public ?string $overrideReason = null,
    ) {}

    public function isPaidStay(): bool
    {
        return $this->propertyId !== null && $this->ratePlanId !== null;
    }

    public function isThirdParty(): bool
    {
        return $this->propertyId === null;
    }
}
