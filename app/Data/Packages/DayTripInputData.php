<?php

namespace App\Data\Packages;

use App\Data\Facilities\TourInputData;
use Spatie\LaravelData\Data;

/**
 * A day trip to add to a trip: the lodge that sells the tour, and the tour with its date, session, party and price. See
 * docs/09-packages/04-cross-property-packages.md#day-trips.
 */
class DayTripInputData extends Data
{
    public function __construct(
        public int $propertyId,
        public TourInputData $tour,
    ) {}
}
