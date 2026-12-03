<?php

namespace App\Http\Requests\Rates;

use App\Models\Property;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RatePlanActivitiesRequest extends FormRequest
{
    /**
     * The `can:settings.manage` route middleware authorizes this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Property $property */
        $property = $this->route('property');

        return [
            'activities' => ['present', 'array', 'max:30'],
            'activities.*.id' => ['nullable', 'integer', 'distinct'],
            'activities.*.facility_id' => ['required', 'integer', Rule::exists('facilities', 'id')->where('property_id', $property->id)],
            'activities.*.facility_session_id' => ['nullable', 'integer', Rule::exists('facility_sessions', 'id')->where('property_id', $property->id)],
            'activities.*.day_offset' => ['required', 'integer', 'between:0,60'],
            'activities.*.is_default_selected' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'activities.*.facility_id.required' => __('Pick an activity.'),
            'activities.*.day_offset.between' => __('Use a stay day from 1 to 61.'),
        ];
    }

    /**
     * @return list<array{id: int|null, facility_id: int, facility_session_id: int|null, day_offset: int, is_default_selected: bool}>
     */
    public function activities(): array
    {
        return array_map(
            fn (array $activity): array => [
                'id' => isset($activity['id']) ? (int) $activity['id'] : null,
                'facility_id' => (int) $activity['facility_id'],
                'facility_session_id' => isset($activity['facility_session_id']) ? (int) $activity['facility_session_id'] : null,
                'day_offset' => (int) $activity['day_offset'],
                'is_default_selected' => (bool) $activity['is_default_selected'],
            ],
            array_values($this->validated('activities')),
        );
    }
}
