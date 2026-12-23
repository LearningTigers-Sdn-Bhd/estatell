<?php

namespace App\Services\Rates;

use App\Models\RatePlan;
use App\Models\RoomType;
use Carbon\CarbonInterface;

/**
 * What to price: one plan and room type, the dates and the party. Departure is the check-out date. `party` is the whole
 * booking on this plan, for a package priced by pax tier; null means this stay's own guests. `reservationId` is the
 * booking the stay belongs to, whose own rooms do not count for dynamic rates. `occupancy` is the percent by date of
 * this room type from `DynamicRates`, for a caller that prices many plans over the same nights; null reads it when needed.
 */
class RateQuoteRequest
{
    /**
     * @param  list<int>  $childAges
     * @param  array<string, int>|null  $occupancy
     */
    public function __construct(
        public readonly RatePlan $ratePlan,
        public readonly RoomType $roomType,
        public readonly CarbonInterface $arrival,
        public readonly CarbonInterface $departure,
        public readonly int $adults,
        public readonly array $childAges = [],
        public readonly int $beds = 1,
        public readonly ?QuoteParty $party = null,
        public readonly ?int $reservationId = null,
        public readonly ?array $occupancy = null,
    ) {}
}
