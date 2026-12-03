<?php

namespace App\Data\Packages;

use Spatie\LaravelData\Data;

/**
 * The package line of a reservations list row or card: the package's name, and where the room is billed (a partner
 * stay) or where else the package stays (the seller). See docs/09-packages/04-cross-property-packages.md#reservations-list.
 */
class ReservationPackageTagData extends Data
{
    public function __construct(
        public string $name,
        public ?string $detail,
    ) {}
}
