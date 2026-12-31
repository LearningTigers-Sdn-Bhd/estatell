<?php

namespace App\Data\StayView;

use App\Enums\PricingBasis;
use App\Enums\RateDerivation;
use Spatie\LaravelData\Data;

/**
 * One rate plan that sells one room type, with its nightly price for each date that has one. The rows come in the
 * order of the room types and then the rate plans, so the first row of a room type is its first plan. A derived plan
 * follows another plan's price, so its price cannot be set on its own.
 */
class RatePriceRowData extends Data
{
    /**
     * @param  int|null  $followsId  The plan a derived plan follows.
     * @param  string|null  $derivationValue  Signed: a negative value lowers the followed plan's price.
     * @param  list<DateRateData>  $days
     */
    public function __construct(
        public int $roomTypeId,
        public string $roomTypeName,
        public int $ratePlanId,
        public string $ratePlanName,
        public PricingBasis $pricingBasis,
        public bool $derived,
        public ?int $followsId,
        public ?string $followsName,
        public ?RateDerivation $derivation,
        public ?string $derivationValue,
        public array $days,
    ) {}
}
