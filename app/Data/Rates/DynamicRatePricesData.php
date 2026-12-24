<?php

namespace App\Data\Rates;

use Spatie\LaravelData\Data;

/** The saved prices of a rate plan in a room type, for the dynamic rates preview. */
class DynamicRatePricesData extends Data
{
    /**
     * @param  array<string, string>  $amounts  Saved price by date. A night with no price is left out.
     */
    public function __construct(
        public int $ratePlanId,
        public int $roomTypeId,
        public string $label,
        public array $amounts,
    ) {}
}
