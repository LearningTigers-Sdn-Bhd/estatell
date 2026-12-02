<?php

namespace App\Http\Requests\UnitOwners;

use Illuminate\Foundation\Http\FormRequest;

class EndRoomOwnerContractRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['ends_on' => ['required', 'date_format:Y-m-d']];
    }
}
