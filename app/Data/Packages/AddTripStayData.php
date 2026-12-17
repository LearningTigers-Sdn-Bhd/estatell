<?php

namespace App\Data\Packages;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * A stay added to a trip from the reservation page: the lodge, the plan (a room rate or a package of that lodge), one room
 * type for every room, and its own dates. The rooms and guests are copied from the reservation. See
 * docs/09-packages/04-cross-property-packages.md#add-stay-to-trip.
 */
class AddTripStayData extends Data
{
    public function __construct(
        public int $propertyId,
        public int $ratePlanId,
        public int $roomTypeId,
        public CarbonImmutable $arrivalDate,
        public CarbonImmutable $departureDate,
    ) {}
}
