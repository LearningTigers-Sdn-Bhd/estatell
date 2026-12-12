<?php

namespace App\Http\Requests\Reservations;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The Room notes Dialog: the unit's notes and its remark of each kind.
 */
class SaveUnitRemarksRequest extends SaveReservationRemarksRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'notes' => ['nullable', 'string', 'max:2000'],
            ...$this->remarkRules(),
        ];
    }
}
