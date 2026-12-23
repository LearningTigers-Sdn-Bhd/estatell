<?php

namespace App\Http\Requests\Property;

use App\Http\Requests\Onboarding\SavePropertyBasicsRequest;
use App\Models\Property;
use App\Services\Property\MalaysianStates;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePropertyProfileRequest extends FormRequest
{
    /** The `can:settings.manage` route middleware authorizes this request. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The Google Maps link sets the property's location; `coordinates` ("lat, lng") is for a link that has none.
     * The registered name, registration number and TIN are on the Business licence tab. Type and country are not here: they seeded the currency, taxes and presets at Basics.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $property = $this->route('property');

        return [
            ...SavePropertyBasicsRequest::identityRules(),
            // Holidays are matched on the state name, so Malaysia picks from the list, as at Basics.
            ...($property instanceof Property && $property->country_code === 'MY' ? ['state_code' => ['nullable', 'string', Rule::in(MalaysianStates::names())]] : []),
            'contact_phone' => ['nullable', 'string', 'max:50'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'about' => ['nullable', 'string', 'max:3000'],
            'google_maps_url' => ['nullable', 'url:http,https', 'max:2048'],
            'coordinates' => ['nullable', 'string', 'max:60'],
        ];
    }
}
