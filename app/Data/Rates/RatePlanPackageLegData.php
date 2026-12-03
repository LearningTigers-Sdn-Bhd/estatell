<?php

namespace App\Data\Rates;

use App\Models\RatePlanPackageLeg;
use Spatie\LaravelData\Data;

/**
 * One stay of a package's suggested itinerary, for the Itinerary tab. `propertyId` null is a third-party hotel.
 */
class RatePlanPackageLegData extends Data
{
    public function __construct(
        public ?int $propertyId,
        public ?int $partnerRatePlanId,
        public int $defaultNights,
        public ?string $thirdPartyName,
    ) {}

    public static function fromModel(RatePlanPackageLeg $leg): self
    {
        return new self($leg->leg_property_id, $leg->partner_rate_plan_id, $leg->default_nights, $leg->third_party_name);
    }
}
