<?php

namespace App\Data\Packages;

use App\Services\Packages\TripSummaryPart;
use Brick\Math\BigDecimal;
use Spatie\LaravelData\Data;

/**
 * More paid than charged on one booking of a trip, at its lodge. `amount` is above 0. `isRefund` is true once the booking
 * is cancelled or completed: the money can only be refunded there. On a live booking it is an advance, a deposit or an overpayment.
 */
class TripCreditData extends Data
{
    public function __construct(
        public string $name,
        public string $reference,
        public string $amount,
        public bool $isRefund,
    ) {}

    public static function fromPart(TripSummaryPart $part): self
    {
        return new self(
            name: $part->name,
            reference: (string) $part->reference,
            amount: (string) BigDecimal::of((string) $part->balance)->negated()->toScale(2),
            isRefund: $part->isOver,
        );
    }
}
