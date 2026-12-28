<?php

namespace App\Services\Folio;

use Carbon\CarbonImmutable;

/**
 * One payment row of a customer document (the booking summary and the folio invoice). `amount` is the ledger amount: negative for a payment (printed in
 * brackets), positive for a refund. `text` is the method, "Refund · {method}", or "Billed to {company}, invoice {number}".
 * `billing` marks a row that moved the balance instead of paying it: `city_ledger` (the City ledger line) or
 * `trip_settlement` (a Trip settlement line; its pair on another folio of the trip cancels it out).
 */
final readonly class DocumentPayment
{
    public function __construct(
        public CarbonImmutable $date,
        public ?string $receiptNumber,
        public string $text,
        public string $amount,
        public ?string $billing = null,
    ) {}

    public function withText(string $text): self
    {
        return new self($this->date, $this->receiptNumber, $text, $this->amount, $this->billing);
    }

    public const BILLING_CITY_LEDGER = 'city_ledger';

    public const BILLING_TRIP_SETTLEMENT = 'trip_settlement';
}
