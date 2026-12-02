<?php

namespace App\Services\UnitOwners;

use App\Data\UnitOwners\OwnerStayRowData;
use Carbon\CarbonImmutable;

/**
 * The stays in an owner's units, read through `UnitOwnerScope`. Stream S3 builds it (the bookings page and the
 * dashboard's next stays). See docs/36-unit-owners/04-owner-portal.md#services.
 */
class OwnerStays
{
    /**
     * The next stays by first owned night, from `$today`. Stub from the foundation: returns no stays until stream S3
     * replaces it.
     *
     * @return list<OwnerStayRowData>
     */
    public function upcoming(UnitOwnerScope $scope, CarbonImmutable $today, int $limit, bool $showAmounts): array
    {
        return [];
    }
}
