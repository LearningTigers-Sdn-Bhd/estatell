<?php

namespace App\Services\Rates\Pricing;

use App\Models\RatePlanPart;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;

/** What one price part takes of a whole stay or tour. */
final readonly class StayPricePart
{
    public function __construct(
        public RatePlanPart $part,
        public Money $amount,
    ) {}

    /**
     * The same proportion of another price: `amount` × `$total` ÷ `$of`.
     */
    public function times(Money $total, Money $of): self
    {
        return $total->isEqualTo($of) ? $this : new self($this->part, self::share($this->amount, $total, $of));
    }

    /**
     * `$amount` × `$total` ÷ `$of`, rounded half up once.
     */
    public static function share(Money $amount, Money $total, Money $of): Money
    {
        if (! $of->isPositive()) {
            return Money::zero($amount->getCurrency());
        }

        return Money::of(
            BigDecimal::of($amount->getAmount())->multipliedBy($total->getAmount())->dividedBy($of->getAmount(), $amount->getAmount()->getScale(), RoundingMode::HalfUp),
            $amount->getCurrency(),
        );
    }
}
