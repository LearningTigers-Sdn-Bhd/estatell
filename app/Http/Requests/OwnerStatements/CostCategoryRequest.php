<?php

namespace App\Http\Requests\OwnerStatements;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class CostCategoryRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:60', 'not_regex:/[\p{C}]/u']];
    }

    public function name(): string
    {
        return Str::squish($this->validated('name'));
    }
}
