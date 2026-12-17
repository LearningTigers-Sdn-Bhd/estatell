<?php

namespace App\Services\Packages;

use App\Services\Folio\FolioInvoiceDocument;

/**
 * One folio on the trip invoice: the lodge and stay it belongs to, and the folio's own invoice as `FolioInvoice` works
 * it out (rooms, lines, taxes and total), printed under one heading.
 */
final readonly class TripInvoicePart
{
    public function __construct(
        public string $heading,
        public FolioInvoiceDocument $invoice,
    ) {}
}
