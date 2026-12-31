<?php

namespace App\Services\CityLedger;

/**
 * Everything the AR receipt PDF shows, already formatted, so the Blade view does no lookups. `total` is a decimal
 * string with two places. `lines` is empty unless the payment covers an agent trip over several properties.
 */
class ArReceiptDocument
{
    /**
     * @param  list<ArReceiptLine>  $lines
     */
    public function __construct(
        public readonly string $receiptNumber,
        public readonly string $receivedOn,
        public readonly string $companyName,
        public readonly string $method,
        public readonly ?string $reference,
        public readonly ?string $notes,
        public readonly string $currency,
        public readonly string $total,
        public readonly string $receivedBy,
        public readonly bool $isVoid,
        public readonly array $lines = [],
    ) {}
}
