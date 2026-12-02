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

    public static function fromMonth(OwnerMonthSummaryData $month, int $arrivalsNext7Days): self
    {
        $data = new self(
            nightsBookedThisMonth: $month->nightsBooked,
            occupancyPercentThisMonth: $month->occupancyPercent,
            arrivalsNext7Days: $arrivalsNext7Days,
            amountThisMonth: $month->amount,
        );

        return $month->amount === null ? $data->exceptPermanently('amountThisMonth') : $data;
    }
}
