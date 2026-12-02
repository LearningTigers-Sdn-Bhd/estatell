<?php

namespace App\Http\Requests\OwnerStatements;

use App\Enums\OwnerRevenueBase;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class StatementSettingsRequest extends FormRequest
{
    /** @return array<string, list<string|Enum>> */
    public function rules(): array
    {
        return [
            'revenue_base' => ['required_without:default_share_percent', 'filled', Rule::enum(OwnerRevenueBase::class)],
            'default_share_percent' => ['required_without:revenue_base', 'filled', 'string', 'decimal:0,2', 'min:0', 'max:100'],
        ];
    }
}
