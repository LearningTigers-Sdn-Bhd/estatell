<?php

namespace App\Services\Folio;

use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * One payment row of a customer document (the booking summary and the folio invoice). `amount` is the ledger amount: negative for a payment (printed in
 * brackets), positive for a refund. `text` is the method, "Refund · {method}", or "Billed to {company}, invoice {number}".
 * `billing` marks a row that moved the balance instead of paying it: `city_ledger` (the City ledger line) or
 * `trip_settlement` (a Trip settlement line; its pair on another folio of the trip cancels it out). `isTripShare` marks a
 * share of one payment for a whole trip, so a document of the whole trip prints the shares as one row (`mergeTripShares()`).
 */
final readonly class DocumentPayment
{
    public function __construct(
        public CarbonImmutable $date,
        public ?string $receiptNumber,
        public string $text,
        public string $amount,
        public ?string $billing = null,
        public bool $isTripShare = false,
    ) {}

    public function withText(string $text): self
    {
        return new self($this->date, $this->receiptNumber, $text, $this->amount, $this->billing, $this->isTripShare);
    }

    /**
     * The rows with the shares of each whole trip payment as one row, at the place of its first share: the amounts add up
     * and the date and the text are the first share's. Every other row stays as it is.
     *
     * @param  list<self>  $payments
     * @return list<self>
     */
    public static function mergeTripShares(array $payments): array
    {
        $rows = [];

        foreach ($payments as $index => $payment) {
            $key = $payment->isTripShare ? 'trip:'.$payment->receiptNumber : $index;
            $first = $rows[$key] ?? null;
            $rows[$key] = $first === null ? $payment : new self($first->date, $first->receiptNumber, $first->text, (string) BigDecimal::of($first->amount)->plus($payment->amount), $first->billing, true);
        }

        return array_values($rows);
    }

    public const BILLING_CITY_LEDGER = 'city_ledger';

    public const BILLING_TRIP_SETTLEMENT = 'trip_settlement';
}
