<?php

namespace App\Http\Requests\Rates;

use App\Models\Property;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Add a market calendar or change one: a shared one on the admin route, or the property's own on its route. The route
 * middleware authorizes this request.
 */
class MarketCalendarRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:100', Rule::unique('market_calendars', 'name')->where('property_id', $this->property()?->id)->ignore($this->route('marketCalendar'))],
            // Only admins turn reminders on, for the shared calendars.
            ...($this->property() === null ? ['reminds_hotels' => ['required', 'boolean']] : []),
        ];
    }

    /** The property on its own route, null on the admin route. */
    public function property(): ?Property
    {
        $property = $this->route('property');

        return $property instanceof Property ? $property : null;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['name.unique' => __('A calendar with this name already exists.')];
    }
}
