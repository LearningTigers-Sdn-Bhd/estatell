<?php

namespace App\Http\Requests\OwnerStatements;

use Illuminate\Foundation\Http\FormRequest;

class OtaCommissionRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'percent' => ['required', 'string', 'decimal:0,2', 'min:0', 'max:100'],
        ];
    }
}
