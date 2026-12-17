<?php

namespace App\Services\Packages;

use App\Services\Folio\DocumentLineGroups;
use Carbon\CarbonImmutable;

/**
 * One stay of a trip on the trip's documents: a lodge's reservation with its rooms and charges, or a third-party hotel
 * with its confirmation number. `lines` and `total` are null without prices, and for a third-party hotel. A partner stay
 * of a package is 0.00: its nights are in the package price.
 */
final readonly class TripSummaryPart
{
    /**
     * @param  list<string>  $rooms
     */
    public function __construct(
        public string $name,
        public ?string $reference,
        public CarbonImmutable $arrival,
        public CarbonImmutable $departure,
        public string $dates,
        public ?string $stamp,
        public array $rooms,
        public ?DocumentLineGroups $lines,
        public ?string $total,
        public bool $isThis,
        public bool $isPartner,
        public bool $isThirdParty,
        public ?string $confirmationNumber,
    ) {}

    public function nights(): int
    {
        return (int) $this->arrival->diffInDays($this->departure);
    }
}
