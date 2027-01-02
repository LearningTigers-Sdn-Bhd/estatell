<?php

namespace App\Services\Rates\Pricing;

use Brick\Money\Money;
use Carbon\CarbonInterface;

/**
 * The price of one night: base, extra guests and children, and supplement. The discount comes from the long-stay rule.
 */
class NightPrice
{
    public function __construct(
        public readonly CarbonInterface $date,
        public readonly Money $base,
        public readonly Money $extra,
        public readonly Money $supplement,
        public readonly Money $discountAmount,
        /** @var list<NightPricePart> A package's price parts, charged on their own items. */
        public readonly array $parts = [],
    ) {}

    public static function of(CarbonInterface $date, Money $base, Money $extra, Money $supplement): self
    {
        return new self($date, $base, $extra, $supplement, Money::zero($base->getCurrency()));
    }

    public function withDiscount(Money $discountAmount): self
    {
        return new self($this->date, $this->base, $this->extra, $this->supplement, $discountAmount, $this->parts);
    }

    /**
     * @param  list<NightPricePart>  $parts
     */
    public function withParts(array $parts): self
    {
        return new self($this->date, $this->base, $this->extra, $this->supplement, $this->discountAmount, $parts);
    }

    /**
     * The `booked_price_parts` rows of the night.
     *
     * @return list<array<string, mixed>>
     */
    public function partColumns(): array
    {
        return array_map(fn (NightPricePart $part): array => $part->toColumns(), $this->parts);
    }

    public function total(): Money
    {
        return $this->base->plus($this->extra)->plus($this->supplement);
    }

    public function net(): Money
    {
        return $this->total()->minus($this->discountAmount);
    }
}
