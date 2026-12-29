<?php

namespace App\Services\Folio;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The amount columns of one printed charge row: how many were sold, the amount before tax, the rate ("8%", "10% + 8%", or
 * null when there is none to print) and the percentage taxes of the row. Flat taxes are not in it: they print in the
 * totals only. Amounts are decimal strings. See docs/12-reservations/08-booking-summary.md#amount-columns.
 */
final readonly class DocumentLineTax
{
    /**
     * @param  int|null  $quantity  Null on a row that sums a whole room (the Summary detail level).
     */
    public function __construct(
        public ?int $quantity,
        public string $net,
        public ?string $rate,
        public string $amount,
    ) {}

    /** The line total stays exact, so a unit price that does not divide evenly is rounded. */
    public function unitPrice(): ?string
    {
        return $this->quantity === null ? null : (string) BigDecimal::of($this->net)->dividedBy($this->quantity, 2, RoundingMode::HalfUp);
    }

    public function total(): string
    {
        return (string) BigDecimal::of($this->net)->plus($this->amount)->toScale(2);
    }

    /** The two rows as one. Rows with different rates print none. */
    public function plus(self $other, ?int $quantity): self
    {
        return new self(
            $quantity,
            (string) BigDecimal::of($this->net)->plus($other->net)->toScale(2),
            $this->rate === $other->rate ? $this->rate : null,
            (string) BigDecimal::of($this->amount)->plus($other->amount)->toScale(2),
        );
    }
}
