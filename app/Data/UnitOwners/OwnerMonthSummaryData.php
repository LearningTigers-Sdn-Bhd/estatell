<?php

namespace App\Data\UnitOwners;

use Spatie\LaravelData\Data;

/**
 * One month of the owner summary. Amount is null unless the property shows amounts.
 */
class OwnerMonthSummaryData extends Data
{
    public function __construct(
        public string $month,
        public int $nightsOwned,
        public int $nightsBlocked,
        public int $nightsBooked,
        public ?int $occupancyPercent,
        public ?string $amount,
    ) {}

    public static function fromCounts(string $month, int $nightsOwned, int $nightsBlocked, int $nightsBooked, ?string $amount): self
    {
        $available = $nightsOwned - $nightsBlocked;
        $data = new self(
            month: $month,
            nightsOwned: $nightsOwned,
            nightsBlocked: $nightsBlocked,
            nightsBooked: $nightsBooked,
            occupancyPercent: $available === 0 ? null : (int) round(100 * $nightsBooked / $available),
            amount: $amount,
        );

        return $amount === null ? $data->exceptPermanently('amount') : $data;
    }
}
