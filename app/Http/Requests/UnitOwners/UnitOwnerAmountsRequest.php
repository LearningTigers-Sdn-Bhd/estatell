<?php

namespace App\Http\Requests\UnitOwners;

use Illuminate\Foundation\Http\FormRequest;

class UnitOwnerAmountsRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['show_amounts' => ['required', 'boolean']];
    }
}
