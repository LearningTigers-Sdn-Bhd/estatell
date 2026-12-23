<?php

namespace App\Http\Requests\OwnerStatements;

use Illuminate\Foundation\Http\FormRequest;

class BuiltInCostCategoryRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['active' => ['required', 'boolean']];
    }
}
