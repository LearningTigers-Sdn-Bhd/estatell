<?php

namespace App\Services\Packages;

use App\Services\Folio\DocumentPayment;
use App\Services\Folio\DocumentTotals;

/**
 * The whole trip on the booking summary and the confirmation letter, from `TripSummary`: every stay in date order, the
 * payments of every lodge, and one total, paid and balance due. Without prices the amounts are null and `payments` is
 * empty. Amounts are decimal strings with two decimals; `balanceDue` is signed (below 0 is a credit).
 */
final readonly class TripSummaryDocument
{
    /**
     * @param  list<TripSummaryPart>  $parts
     * @param  list<DocumentPayment>  $payments
     * @param  list<string>  $taxNotes
     */
    public function __construct(
        public array $parts,
        public bool $showPrices,
        public array $payments,
        public ?string $total,
        public ?string $paid,
        public ?string $billed,
        public ?string $balanceDue,
        public ?string $balanceInWords,
        public array $taxNotes = [],
        /** The dates and nights of the whole trip: "3–5 Jan 2027, 2 nights". */
        public string $stay = '',
        /** What pays every stay in full, as `TripPaymentPlanner` splits it: a stay in credit does not lower it. */
        public ?string $amountToPay = null,
        /** The totals block of every lodge together, only on a print with tax columns and charges. */
        public ?DocumentTotals $totals = null,
    ) {}
}
