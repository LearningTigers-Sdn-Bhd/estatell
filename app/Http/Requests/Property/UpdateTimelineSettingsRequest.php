<?php

namespace App\Http\Requests\Property;

use App\Enums\OccupancyPosition;
use App\Enums\TimelineOccupancyRows;
use App\Models\Property;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTimelineSettingsRequest extends FormRequest
{
    /** The `can:settings.manage` route middleware authorizes this request. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Each control saves on its own, so every field is optional. The default rate plan must be an active plan of this
     * property, or null for the first plan.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Property $property */
        $property = $this->route('property');

        return [
            'occupancy_position' => ['sometimes', Rule::enum(OccupancyPosition::class)],
            'occupancy_rows' => ['sometimes', Rule::enum(TimelineOccupancyRows::class)],
            'default_rate_plan_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('rate_plans', 'id')->where('property_id', $property->id)->whereNull('archived_at'),
            ],
        ];
    }
}
