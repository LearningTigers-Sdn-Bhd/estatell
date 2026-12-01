<?php

namespace App\Http\Requests\Pos;

use App\Enums\PosPromotionKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePosPromotionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'pos_outlet_id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::enum(PosPromotionKind::class)],
            'code' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'discount_type' => ['required', Rule::in(['percent', 'fixed'])],
            'discount_value' => ['required', 'numeric', 'gt:0'],
            'min_spend' => ['nullable', 'numeric', 'min:0'],
            'buy_quantity' => ['nullable', 'integer', 'min:1', 'max:20'],
            'get_quantity' => ['nullable', 'integer', 'min:1', 'max:20'],
            'target_type' => ['required', Rule::in(['all', 'category', 'item'])],
            'target_ids' => ['nullable', 'array'],
            'target_ids.*' => ['integer'],
            'days_of_week' => ['nullable', 'array'],
            'days_of_week.*' => ['integer', 'between:1,7'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'starts_at' => ['nullable', 'date_format:Y-m-d'],
            'ends_at' => ['nullable', 'date_format:Y-m-d'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'priority' => ['sometimes', 'integer', 'min:0', 'max:999'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
