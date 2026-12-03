<?php

namespace App\Data\Packages;

use App\Data\Shared\BadgeData;
use Spatie\LaravelData\Data;

/**
 * The package a reservation belongs to, for the reservation page: this reservation's role, the selling reservation and
 * every stay in itinerary order. See docs/09-packages/04-cross-property-packages.md#reservation-page.
 */
class ReservationPackageData extends Data
{
    /**
     * @param  list<ReservationPackageStayData>  $stays
     */
    public function __construct(
        public BadgeData $role,
        public bool $isSeller,
        public string $sellerReference,
        public string $sellerPropertyName,
        public array $stays,
    ) {}
}
