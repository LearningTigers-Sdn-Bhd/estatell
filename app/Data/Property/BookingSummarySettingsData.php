<?php

namespace App\Data\Property;

use App\Enums\BookingSummaryTitle;
use App\Enums\DocumentDetailLevel;
use App\Models\BookingSummarySetting;
use Spatie\LaravelData\Data;

/**
 * The Booking summary settings page. See docs/12-reservations/08-booking-summary.md#settings.
 */
class BookingSummarySettingsData extends Data
{
    public function __construct(
        public BookingSummaryTitle $title,
        public bool $showUnitOnLines,
        public DocumentDetailLevel $detailLevel,
        public bool $taxBreakdown,
        public bool $showTaxColumns,
        public bool $showAmountInWords,
        public bool $showCancellationPolicy,
        public bool $showPaymentDetails,
        public bool $showBillToAddress,
        public bool $showCompanyTaxNumbers,
    ) {}

    public static function fromModel(BookingSummarySetting $settings): self
    {
        return new self(
            title: $settings->title,
            showUnitOnLines: $settings->show_unit_on_lines,
            detailLevel: $settings->detail_level,
            taxBreakdown: $settings->tax_breakdown,
            showTaxColumns: $settings->show_tax_columns,
            showAmountInWords: $settings->show_amount_in_words,
            showCancellationPolicy: $settings->show_cancellation_policy,
            showPaymentDetails: $settings->show_payment_details,
            showBillToAddress: $settings->show_bill_to_address,
            showCompanyTaxNumbers: $settings->show_company_tax_numbers,
        );
    }
}
