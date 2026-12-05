<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The rate plan for bookings on unmapped OTA rates; null refuses them. The Action checks that the plan is on the channel
 * manager for the property. The `can:admin` route middleware authorizes this request.
 */
class SetChannelUnmappedRatePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'rate_plan_id' => ['present', 'nullable', 'integer'],
        ];
    }

    public function ratePlanId(): ?int
    {
        return $this->validated('rate_plan_id') === null ? null : (int) $this->validated('rate_plan_id');
    }
}
