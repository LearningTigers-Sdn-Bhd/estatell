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
}
