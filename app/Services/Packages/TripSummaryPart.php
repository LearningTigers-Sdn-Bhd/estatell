<?php

namespace App\Services\Packages;

use App\Services\Folio\DocumentLineGroups;
use App\Services\Reservations\BookingSummaryRoom;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * One stay of a trip on the trip's documents: a lodge's reservation with its rooms and charges, or a third-party hotel
 * with its confirmation number. `lines` and `total` are null without prices, and for a third-party hotel. A partner stay
 * of a package is 0.00: its nights are in the package price.
 */
final readonly class TripSummaryPart
{
    /**
     * @param  list<BookingSummaryRoom>  $rooms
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
        public bool $isCancelled = false,
    ) {}

    /**
     * Whether the print lists this stay's charges. A partner stay in the package price has only 0.00 lines, so it does
     * not, unless its lodge charges something of its own, such as a tax per night. A rounding alone does
     * not count: it prints in the totals.
     */
    public function hasCharges(): bool
    {
        return $this->lines !== null
            && ($this->lines->groups !== [] || $this->lines->taxes !== [])
            && (! $this->isPartner || ! BigDecimal::of($this->lines->total)->isEqualTo($this->lines->rounding ?? '0'));
    }

    public function nights(): int
    {
        return (int) $this->arrival->diffInDays($this->departure);
    }
}
