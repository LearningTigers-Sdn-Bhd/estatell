<?php

namespace App\Services\Rates\Pricing;

use App\Enums\PackagePriceSource;
use Brick\Money\Money;

/**
 * One part of a package's stay price, for the booking page's breakdown: adults, a child, the single supplement, beds,
 * or a room with its extra guests. `extra` parts are the children and extra guests (`NightPrice::$extra`).
 */
final readonly class PackagePricePart
{
    public function __construct(
        public string $label,
        public int $quantity,
        public Money $unitAmount,
        public Money $amount,
        public bool $extra = false,
        public PackagePriceSource $source = PackagePriceSource::RowPrice,
        public ?int $ageGroupId = null,
    ) {}
}
