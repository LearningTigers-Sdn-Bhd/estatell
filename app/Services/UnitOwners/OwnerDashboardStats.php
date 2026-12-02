<?php

namespace App\Services\UnitOwners;

use App\Data\UnitOwners\OwnerDashboardStatsData;
use Carbon\CarbonImmutable;

/**
 * The four dashboard figures for this month, read through `UnitOwnerScope`. Stream S4 builds it.
 * See docs/36-unit-owners/04-owner-portal.md#dashboard-stats-ownerdashboardstatsdata.
 */
class OwnerDashboardStats
{
    /**
     * Stub from the foundation: returns zeros until stream S4 replaces it.
     */
    public function for(UnitOwnerScope $scope, CarbonImmutable $today, bool $showAmounts): OwnerDashboardStatsData
    {
        return new OwnerDashboardStatsData(
            nightsBookedThisMonth: 0,
            occupancyPercentThisMonth: null,
            arrivalsNext7Days: 0,
            amountThisMonth: $showAmounts ? '0.00' : null,
        );
    }
}
