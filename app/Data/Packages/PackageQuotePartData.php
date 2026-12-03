<?php

namespace App\Data\Packages;

use App\Services\Rates\Pricing\PackagePricePart;
use Spatie\LaravelData\Data;

/**
 * One part of a room's package price in the booking page's summary: "2 × Adults 1,068.00 = 2,136.00".
 */
class PackageQuotePartData extends Data
{
    public function __construct(
        public string $label,
        public int $quantity,
        public string $unitAmount,
        public string $amount,
    ) {}

    public static function fromPart(PackagePricePart $part): self
    {
        return new self($part->label, $part->quantity, (string) $part->unitAmount->getAmount(), (string) $part->amount->getAmount());
    }
}
