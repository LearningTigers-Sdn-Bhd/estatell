<?php

namespace App\Services\Folio;

use App\Models\BookingSummarySetting;
use App\Models\PrintSetting;

/**
 * How the line grouper builds a document's lines. The booking summary and the invoices have their own switches, so
 * each passes its own options. See docs/02-property/05-printing-settings.md#line-grouper.
 */
final readonly class DocumentLineOptions
{
    public function __construct(
        public bool $unitOnLines = true,
        public bool $nightlyBreakdown = false,
        public bool $taxBreakdown = true,
        public bool $amountInWords = false,
    ) {}

    /** The folio invoice and the AR invoice: the switches of the Invoices page. */
    public static function forInvoices(PrintSetting $settings): self
    {
        return new self(
            unitOnLines: $settings->show_unit_on_lines,
            nightlyBreakdown: $settings->nightly_breakdown,
            taxBreakdown: $settings->tax_breakdown,
            amountInWords: $settings->show_amount_in_words,
        );
    }

    /** The booking summary of a reservation or an event. */
    public static function forBookingSummary(BookingSummarySetting $settings): self
    {
        return new self(
            unitOnLines: $settings->show_unit_on_lines,
            nightlyBreakdown: $settings->nightly_breakdown,
            taxBreakdown: $settings->tax_breakdown,
            amountInWords: $settings->show_amount_in_words,
        );
    }
}
