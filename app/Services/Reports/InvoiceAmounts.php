<?php

namespace App\Services\Reports;

use Brick\Math\BigDecimal;

/**
 * The money of one invoice, worked out by `InvoiceFigures` from the folio lines as they are now, as the invoice prints
 * them. `charges` is the Charge and Adjustment lines, `tax` the Tax lines, `paid` the payments net of refunds and
 * `cityLedger` what was settled to the city ledger, both positive. `balance` is the plain sum of the lines, so
 * `charges + tax - paid - cityLedger = balance`.
 */
final readonly class InvoiceAmounts
{
    public function __construct(
        public BigDecimal $charges,
        public BigDecimal $tax,
        public BigDecimal $paid,
        public BigDecimal $cityLedger,
        public BigDecimal $balance,
    ) {}

    public static function zero(): self
    {
        return new self(BigDecimal::zero(), BigDecimal::zero(), BigDecimal::zero(), BigDecimal::zero(), BigDecimal::zero());
    }

    /**
     * The amounts of two invoices added up: a trip invoice covers the folios of every stay.
     */
    public function plus(self $other): self
    {
        return new self(
            $this->charges->plus($other->charges),
            $this->tax->plus($other->tax),
            $this->paid->plus($other->paid),
            $this->cityLedger->plus($other->cityLedger),
            $this->balance->plus($other->balance),
        );
    }

    public function total(): BigDecimal
    {
        return $this->charges->plus($this->tax);
    }
}
