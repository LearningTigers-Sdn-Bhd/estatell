<?php

namespace App\Models;

use App\Enums\PdfFont;
use App\Enums\PdfFontSize;
use App\Enums\PdfTableStyle;
use Database\Factories\PrintSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * How the property's PDFs look, and the line switches of the folio invoice and the AR invoice (the Invoices page). It
 * stores switches and the payment notes, never other values: the header reads the values from the property, its logo
 * and its taxes. The booking summary has its own BookingSummarySetting. See docs/02-property/05-printing-settings.md.
 *
 * @property int $id
 * @property int $property_id
 * @property PdfFont $font
 * @property PdfFontSize $font_size
 * @property PdfTableStyle $table_style
 * @property bool $show_logo
 * @property bool $show_address
 * @property bool $show_contact
 * @property bool $show_registration_number
 * @property bool $show_tin
 * @property string|null $footer_text
 * @property bool $show_unit_on_lines
 * @property bool $nightly_breakdown
 * @property bool $tax_breakdown
 * @property bool $show_amount_in_words
 * @property bool $show_signature_lines
 * @property bool $combine_price_parts The parts of a package price with the same taxes print on one line, on the booking summary too.
 * @property string|null $bank_details
 */
#[Fillable([
    'font', 'font_size', 'table_style', 'show_logo', 'show_address', 'show_contact', 'show_registration_number', 'show_tin', 'footer_text',
    'show_unit_on_lines', 'nightly_breakdown', 'tax_breakdown', 'show_amount_in_words',
    'show_signature_lines', 'combine_price_parts', 'bank_details',
])]
class PrintSetting extends Model
{
    /** @use HasFactory<PrintSettingFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'font' => PdfFont::class,
            'font_size' => PdfFontSize::class,
            'table_style' => PdfTableStyle::class,
            'show_logo' => 'boolean',
            'show_address' => 'boolean',
            'show_contact' => 'boolean',
            'show_registration_number' => 'boolean',
            'show_tin' => 'boolean',
            'show_unit_on_lines' => 'boolean',
            'nightly_breakdown' => 'boolean',
            'tax_breakdown' => 'boolean',
            'show_amount_in_words' => 'boolean',
            'show_signature_lines' => 'boolean',
            'combine_price_parts' => 'boolean',
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * The taxes whose registration numbers the header shows.
     *
     * @return BelongsToMany<Tax, $this>
     */
    public function taxes(): BelongsToMany
    {
        return $this->belongsToMany(Tax::class, 'print_setting_taxes');
    }
}
