<?php

namespace App\Data\Rates;

use App\Models\Rate;
use Spatie\LaravelData\Data;

/** One date of one plan row in the rate calendar: the price shown and the selling restrictions. */
class RateCalendarCellData extends Data
{
    /**
     * @param  list<RateCalendarOccupancyData>  $occupancy  Explicit prices by adult count, by adults. Empty for a derived plan.
     * @param  list<RateCalendarHourData>  $hours  Day use prices by number of hours. Empty for every other plan.
     * @param  string|null  $dynamicAmount  The price guests pay now, when the occupancy changes `amount`. Null when it does not.
     * @param  list<RateCalendarGuestPriceData>  $guestPrices  Every price of a package on the date, the fewest guests first. Empty for every other plan.
     * @param  bool  $arrivalNotAllowed  A package date whose weekday the package cannot start on. The price is still shown.
     */
    public function __construct(
        public string $date,
        public ?string $amount,
        public ?int $minStay,
        public ?int $maxStay,
        public bool $closedToArrival,
        public bool $closedToDeparture,
        public bool $stopSell,
        public array $occupancy = [],
        public bool $arrivalNotAllowed = false,
        public array $hours = [],
        public ?string $dynamicAmount = null,
        public array $guestPrices = [],
    ) {}

    /** The price guests pay now. */
    public function currentAmount(): ?string
    {
        return $this->dynamicAmount ?? $this->amount;
    }

    /**
     * Load the rate's `occupancyPrices` first.
     *
     * @param  string|null  $amount  The price to show. A derived plan passes its calculated price.
     */
    public static function fromRate(Rate $rate, ?string $amount, ?string $dynamicAmount = null): self
    {
        return new self(
            date: $rate->date->toDateString(),
            amount: $amount,
            minStay: $rate->min_stay,
            maxStay: $rate->max_stay,
            closedToArrival: $rate->closed_to_arrival,
            closedToDeparture: $rate->closed_to_departure,
            stopSell: $rate->stop_sell,
            occupancy: array_values($rate->occupancyPrices->sortBy('adults')->map(RateCalendarOccupancyData::fromModel(...))->all()),
            dynamicAmount: $dynamicAmount,
        );
    }

    /**
     * A Day use date: the lowest hour price is the amount shown, and every hour price is listed. Load the rate's `hourPrices` first.
     */
    public static function forDayUse(Rate $rate): self
    {
        $hours = $rate->hourPrices->sortBy('hours')->values();
        $lowest = $hours->min(fn ($price): float => (float) $price->amount);

        return new self(
            date: $rate->date->toDateString(),
            amount: $lowest === null ? null : $hours->first(fn ($price): bool => (float) $price->amount === $lowest)->amount,
            minStay: null,
            maxStay: null,
            closedToArrival: false,
            closedToDeparture: false,
            stopSell: $rate->stop_sell,
            hours: array_values($hours->map(RateCalendarHourData::fromModel(...))->all()),
        );
    }

    /**
     * A package date in a price period: the price of the whole stay for guests arriving that day, with the restrictions
     * of the date's rate row when it has one. A package has no prices by adults. The amount shown is the price for the
     * fewest guests.
     *
     * @param  non-empty-list<RateCalendarGuestPriceData>  $guestPrices  The fewest guests first.
     */
    public static function forPackage(?Rate $rate, string $date, array $guestPrices, bool $arrivalNotAllowed): self
    {
        return new self(
            date: $date,
            amount: $guestPrices[0]->amount,
            minStay: $rate?->min_stay,
            maxStay: $rate?->max_stay,
            closedToArrival: $rate->closed_to_arrival ?? false,
            closedToDeparture: $rate->closed_to_departure ?? false,
            stopSell: $rate->stop_sell ?? false,
            occupancy: [],
            arrivalNotAllowed: $arrivalNotAllowed,
            guestPrices: $guestPrices,
        );
    }

    /**
     * A derived plan date with a calculated price and no restriction row of its own.
     */
    public static function priceOnly(string $date, ?string $amount, ?string $dynamicAmount = null): self
    {
        return new self($date, $amount, null, null, false, false, false, dynamicAmount: $dynamicAmount);
    }
}
