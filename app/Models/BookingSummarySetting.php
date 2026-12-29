<?php

namespace App\Models;

use App\Enums\BookingSummaryTitle;
use App\Enums\DocumentDetailLevel;
use Database\Factories\BookingSummarySettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What the booking summary shows. Its own switches, apart from the invoices' ones on PrintSetting.
 * See docs/12-reservations/08-booking-summary.md#settings.
 *
 * @property int $id
 * @property int $property_id
 * @property BookingSummaryTitle $title
 * @property bool $show_unit_on_lines
 * @property DocumentDetailLevel $detail_level
 * @property bool $tax_breakdown
 * @property bool $show_tax_columns
 * @property bool $show_amount_in_words
 * @property bool $show_cancellation_policy
 * @property bool $show_payment_details
 * @property bool $show_bill_to_address
 * @property bool $show_company_tax_numbers
 */
#[Fillable([
    'title', 'detail_level', 'show_unit_on_lines', 'tax_breakdown', 'show_tax_columns', 'show_amount_in_words', 'show_cancellation_policy',
    'show_payment_details', 'show_bill_to_address', 'show_company_tax_numbers',
])]
class BookingSummarySetting extends Model
{
    /** @use HasFactory<BookingSummarySettingFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'title' => BookingSummaryTitle::class,
            'detail_level' => DocumentDetailLevel::class,
            'show_unit_on_lines' => 'boolean',
            'tax_breakdown' => 'boolean',
            'show_tax_columns' => 'boolean',
            'show_amount_in_words' => 'boolean',
            'show_cancellation_policy' => 'boolean',
            'show_payment_details' => 'boolean',
            'show_bill_to_address' => 'boolean',
            'show_company_tax_numbers' => 'boolean',
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
