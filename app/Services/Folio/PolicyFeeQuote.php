<?php

namespace App\Services\Folio;

use App\Models\BookedPricePart;
use App\Services\Catalogues\TaxCalculationResult;
use Brick\Money\Money;

/** A policy fee with its taxes: the fee's own charge (null when the parts take all of it) and one for each price part. */
final readonly class PolicyFeeQuote
{
    /**
     * @param  list<array{part: BookedPricePart, amount: Money, tax: TaxCalculationResult}>  $parts  Empty when the whole fee is taxed as one.
     */
    public function __construct(
        public ?Money $own,
        public ?TaxCalculationResult $ownTax,
        public array $parts,
        public ?Money $grossAmount,
        public ?string $refusalReason = null,
    ) {}

    public static function refused(string $reason): self
    {
        return new self(null, null, [], null, $reason);
    }

    public function isCalculated(): bool
    {
        return $this->refusalReason === null;
    }
}
