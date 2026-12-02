<?php

namespace App\Http\Requests\Property;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateBookingSummarySettingsRequest extends FormRequest
{
    /** The switches of the Booking summary page, both tabs. */
    public const array SWITCHES = [
        'show_unit_on_lines', 'nightly_breakdown', 'tax_breakdown', 'show_amount_in_words', 'show_cancellation_policy',
        'show_payment_details',
    ];

    /** The `can:settings.manage` route middleware authorizes this request. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Each tab sends only its own switches, so every switch is optional.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return array_fill_keys(self::SWITCHES, ['sometimes', 'boolean']);
    }
}
