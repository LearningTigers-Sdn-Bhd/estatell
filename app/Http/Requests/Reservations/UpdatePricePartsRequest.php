<?php

namespace App\Http\Requests\Reservations;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePricePartsRequest extends FormRequest
{
    /**
     * The `can:reservations.change-price` route middleware authorizes this request.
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
            'reason' => ['required', 'string', 'max:500'],
            'difference' => ['required', 'regex:/^-?\d{1,12}(\.\d{1,2})?$/'],
        ];
    }
}
