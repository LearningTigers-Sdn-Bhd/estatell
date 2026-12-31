<?php

namespace App\Services\Payments;

use App\Models\Property;

/**
 * Everything the receipt PDF shows, already formatted, so the Blade views do no lookups. Amounts are decimal strings
 * with two places. `surcharge` and `surchargeTax` are null when the payment had no fee. `receivedOn` is set only when the
 * money came in on another day than the posting date; `receivedAt` is when staff recorded it. `issuer` is the property whose
 * letterhead and number the receipt has. The receipt of a whole trip payment has `trip` (its dates and properties) and
 * `shares` (a line per stay) in place of the one reservation and folio, and its amounts are the sums of the shares.
 */
class ReceiptDocument
{
    /**
     * @param  list<ReceiptShare>  $shares
     */
    public function __construct(
        public readonly Property $issuer,
        public readonly string $receiptNumber,
        public readonly string $postingDate,
        public readonly string $receivedAt,
        public readonly string $payerName,
        public readonly string $reservationReference,
        public readonly string $folioNumber,
        public readonly string $method,
        public readonly ?string $reference,
        public readonly string $purpose,
        public readonly string $currency,
        public readonly string $amountPaid,
        public readonly ?string $surcharge,
        public readonly ?string $surchargeTax,
        public readonly string $total,
        public readonly string $receivedBy,
        public readonly ?string $receivedOn = null,
        public readonly ?string $notes = null,
        public readonly ?string $trip = null,
        public readonly array $shares = [],
    ) {}
}
