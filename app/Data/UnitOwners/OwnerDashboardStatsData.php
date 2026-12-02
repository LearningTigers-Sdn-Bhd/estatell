<?php

namespace App\Data\UnitOwners;

use Spatie\LaravelData\Data;

/**
 * The four figures on the owner dashboard, for this month. Amount is null unless the property shows amounts.
 */
class OwnerDashboardStatsData extends Data
{
    public function __construct(
        public int $nightsBookedThisMonth,
        public ?int $occupancyPercentThisMonth,
        public int $arrivalsNext7Days,
        public ?string $amountThisMonth,
    ) {}
}
