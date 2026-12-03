<?php

namespace App\Http\Requests\Reservations;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The package price the New package booking page shows: the package, its first day, and the selling lodge's rooms.
 */
class QuotePackageBookingRequest extends FormRequest
{
    /**
     * The `can:reservations.manage` route middleware authorizes this request.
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
            'start_date' => ['required', 'date_format:Y-m-d'],
            'room_type_id' => ['required', 'integer'],
            'rooms' => ['required', 'array', 'min:1', 'max:20'],
            'rooms.*.adults' => ['required', 'integer', 'between:1,20'],
            'rooms.*.child_ages' => ['nullable', 'array', 'max:10'],
            'rooms.*.child_ages.*' => ['integer', 'between:0,17'],
            'rooms.*.room_type_id' => ['nullable', 'integer'],
        ];
    }
}
