<?php

namespace App\Http\Requests\Facilities;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The Book tour Sheet's quote: a day package, its date and the party.
 */
class TourQuoteRequest extends FormRequest
{
    use TourPartyMessages;

    /**
     * The `can:facilities.book` route middleware authorizes this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'rate_plan_id' => ['required', 'integer'],
            'tour_date' => ['required', 'date_format:Y-m-d'],
            'adults' => ['required', 'integer', 'between:1,99'],
            'child_ages' => ['nullable', 'array', 'max:30'],
            'child_ages.*' => ['integer', 'between:0,17'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->partyMessages();
    }
}
