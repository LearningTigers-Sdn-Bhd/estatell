<?php

namespace App\Data\Rates;

use App\Models\PackagePrice;
use Spatie\LaravelData\Data;

/**
 * One price of a package on one arrival date, shown in the rate calendar: the paying guests it is for (`minPax` to
 * `maxPax`, null is open) and the arrival period it covers.
 */
class RateCalendarGuestPriceData extends Data
{
    public function __construct(
        public ?int $minPax,
        public ?int $maxPax,
        public string $amount,
        public string $arrivalFrom,
        public string $arrivalTo,
    ) {}

    /**
     * @param  string  $amount  The price to show. A package that follows another passes its calculated price.
     */
    public static function fromModel(PackagePrice $price, string $amount): self
    {
        return new self(
            minPax: $price->min_pax,
            maxPax: $price->max_pax,
            amount: $amount,
            arrivalFrom: $price->arrival_from->toDateString(),
            arrivalTo: $price->arrival_to->toDateString(),
        );
    }
}
