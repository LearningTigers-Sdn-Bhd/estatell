<?php

namespace App\Http\Requests\OwnerStatements;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class StopPropertyCostRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['month' => ['required', 'date_format:Y-m', 'regex:/\A20[0-9]{2}-/']];
    }

    public function month(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->validated('month').'-01');
    }
}
