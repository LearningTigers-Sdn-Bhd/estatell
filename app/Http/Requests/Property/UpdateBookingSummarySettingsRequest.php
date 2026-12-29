<?php

namespace App\Http\Requests\Property;

use App\Enums\BookingSummaryTitle;
use App\Enums\DocumentDetailLevel;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBookingSummarySettingsRequest extends FormRequest
{
    /** The switches of the Booking summary page, both tabs. */
    public const array SWITCHES = [
        'show_unit_on_lines', 'tax_breakdown', 'show_tax_columns', 'show_amount_in_words', 'show_cancellation_policy',
        'show_payment_details', 'show_bill_to_address', 'show_company_tax_numbers',
    ];

    /** The `can:settings.manage` route middleware authorizes this request. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Each tab sends only its own fields, so every field is optional.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', Rule::enum(BookingSummaryTitle::class)],
            'detail_level' => ['sometimes', Rule::enum(DocumentDetailLevel::class)],
            ...array_fill_keys(self::SWITCHES, ['sometimes', 'boolean']),
        ];
    }
}
