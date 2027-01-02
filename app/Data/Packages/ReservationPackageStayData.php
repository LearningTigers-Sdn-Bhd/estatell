<?php

namespace App\Data\Packages;

use Spatie\LaravelData\Data;

/**
 * One stay of the package on the reservation page: a lodge (with its reservation reference, and a link when the user
 * may open that lodge) or a third-party hotel (with its confirmation number). Dates are `Y-m-d`. `canCancel` offers the
 * Package card's Cancel: a Confirmed partner stay (no guest in house yet) at another lodge the user can open; `CancelLinkedPackageStay` checks the rest. `overlaps`: a live stay whose nights overlap another live stay's.
 * A day trip has `tourName` and `eventId` (its event) and no `reservationId`; its `canCancel` is a live one at a lodge the user can open.
 */
class ReservationPackageStayData extends Data
{
    public function __construct(
        public int $legOrder,
        public string $name,
        public ?string $arrival,
        public ?string $departure,
        public ?string $reference,
        public ?string $href,
        public bool $isThis,
        public bool $isSeller,
        public bool $isThirdParty,
        public ?string $confirmationNumber,
        public bool $isCancelled = false,
        public ?int $reservationId = null,
        public bool $canCancel = false,
        public bool $overlaps = false,
        public ?string $tourName = null,
        public ?int $eventId = null,
    ) {}
}
