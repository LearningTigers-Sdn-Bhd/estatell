<?php

namespace App\Services\Folio;

use App\Enums\DocumentDetailLevel;
use App\Models\BookingSummarySetting;
use App\Models\PrintSetting;

/**
 * How the line grouper builds a document's lines. The booking summary and the invoices have their own switches, so
 * each passes its own options. See docs/02-property/05-printing-settings.md#line-grouper.
 */
final readonly class DocumentLineOptions
{
    /**
     * @param  bool  $oneRowPerUnit  One row per unit with its total, and one "Other charges" row. Ignores the unit on lines and the nightly breakdown.
     * @param  bool  $amountColumns  A printed proforma: each line has its quantity, unit price and total.
     * @param  bool  $taxColumns  With `amountColumns`, each line has its percentage taxes too. The rows need their `source`.
     * @param  bool  $combineParts  The parts of one price that have the same taxes print on one line. The rows need their `source`.
     */
    public function __construct(
        public bool $unitOnLines = true,
        public bool $nightlyBreakdown = false,
        public bool $oneRowPerUnit = false,
        public bool $taxBreakdown = true,
        public bool $amountInWords = false,
        public bool $amountColumns = false,
        public bool $taxColumns = false,
        public bool $combineParts = false,
    ) {}

    /** The folio invoice and the AR invoice: the switches of the Invoices page. */
    public static function forInvoices(PrintSetting $settings): self
    {
        return new self(
            unitOnLines: $settings->show_unit_on_lines,
            nightlyBreakdown: $settings->nightly_breakdown,
            taxBreakdown: $settings->tax_breakdown,
            amountInWords: $settings->show_amount_in_words,
            combineParts: $settings->combine_price_parts,
        );
    }

    /**
     * The booking summary of a reservation, by its detail level.
     *
     * @param  bool  $forPrint  False when only its money is read.
     * @param  bool|null  $taxColumns  Null follows the settings.
     * @param  bool  $combineParts  As the invoices print them (`print_settings.combine_price_parts`), so the two agree.
     */
    public static function forBookingSummary(BookingSummarySetting $settings, bool $forPrint = false, ?bool $taxColumns = null, bool $combineParts = false): self
    {
        return new self(
            unitOnLines: $settings->show_unit_on_lines,
            nightlyBreakdown: $settings->detail_level === DocumentDetailLevel::Detailed,
            oneRowPerUnit: $settings->detail_level === DocumentDetailLevel::Summary,
            taxBreakdown: $settings->tax_breakdown,
            amountInWords: $settings->show_amount_in_words,
            amountColumns: $forPrint,
            taxColumns: $forPrint && ($taxColumns ?? $settings->show_tax_columns),
            combineParts: $combineParts,
        );
    }

    /**
     * The booking summary of an event. An event has no units, so Summary would print one "Other charges" row: it
     * prints as Standard instead. It never has tax columns.
     */
    public static function forEventBookingSummary(BookingSummarySetting $settings): self
    {
        return new self(
            unitOnLines: $settings->show_unit_on_lines,
            nightlyBreakdown: $settings->detail_level === DocumentDetailLevel::Detailed,
            taxBreakdown: $settings->tax_breakdown,
            amountInWords: $settings->show_amount_in_words,
            amountColumns: true,
        );
    }
}
