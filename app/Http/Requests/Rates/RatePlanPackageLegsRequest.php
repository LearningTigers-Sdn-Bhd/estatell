<?php

namespace App\Http\Requests\Rates;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class RatePlanPackageLegsRequest extends FormRequest
{
    /**
     * The `can:settings.manage` route middleware authorizes this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * A stay at a lodge sends `property_id`; a third-party hotel sends no lodge and its name. `SaveRatePlanPackageLegs`
     * checks the lodges and plans.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'legs' => ['present', 'array', 'max:6'],
            'legs.*.property_id' => ['nullable', 'integer'],
            'legs.*.partner_rate_plan_id' => ['nullable', 'integer'],
            'legs.*.default_nights' => ['required', 'integer', 'between:1,30'],
            'legs.*.third_party_name' => ['nullable', 'required_without:legs.*.property_id', 'string', 'max:150'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'legs.*.third_party_name.required_without' => __('Enter the hotel name.'),
        ];
    }

    /**
     * @return list<array{property_id: int|null, partner_rate_plan_id: int|null, default_nights: int, third_party_name: string|null}>
     */
    public function legs(): array
    {
        return array_map(
            fn (array $leg): array => [
                'property_id' => isset($leg['property_id']) ? (int) $leg['property_id'] : null,
                'partner_rate_plan_id' => isset($leg['partner_rate_plan_id']) ? (int) $leg['partner_rate_plan_id'] : null,
                'default_nights' => (int) $leg['default_nights'],
                'third_party_name' => isset($leg['property_id']) ? null : ($leg['third_party_name'] ?? null),
            ],
            array_values($this->validated('legs')),
        );
    }
}
