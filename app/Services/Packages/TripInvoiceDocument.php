<?php

namespace App\Services\Packages;

use App\Services\Folio\DocumentPayment;
use Brick\Money\Currency;
use Carbon\CarbonImmutable;

/**
 * Everything the trip invoice PDF prints, worked out by `TripInvoice`. `strip` is the lead folio's info strip with the
 * whole trip's dates. `parts` are the folios, a lodge at a time. Amounts are decimal strings with two decimals; the
 * balance is signed.
 */
final readonly class TripInvoiceDocument
{
    /**
     * @param  list<array{label: string, lines: list<string>}>  $strip
     * @param  list<TripInvoicePart>  $parts
     * @param  list<DocumentPayment>  $payments
     * @param  list<string>  $taxNotes
     */
    public function __construct(
        public string $invoiceNumber,
        public CarbonImmutable $issuedOn,
        public Currency $currency,
        public array $strip,
        public array $parts,
        public array $payments,
        public string $total,
        public string $balance,
        public ?string $totalInWords,
        public bool $showSignatureLines,
        public array $taxNotes,
    ) {}
}
