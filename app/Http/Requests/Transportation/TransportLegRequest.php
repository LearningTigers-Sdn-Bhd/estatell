<?php

namespace App\Http\Requests\Transportation;

use App\Actions\Transportation\SetTransportLeg;
use App\Data\Transportation\TransportLegData;
use App\Enums\TransportChargeType;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Set one leg from the reservation's Transport tab or the Units tab. The mode and direction come from the URL; `part`
 * (default 1) names a part of a transfer in parts. Only the
 * shape is checked here; `SetTransportLeg` checks the unit, the route, the departure and the time, and refuses with a
 * code. See docs/24-transportation/06-legs.md#transport-tab.
 */
class TransportLegRequest extends FormRequest
{
    /**
     * The `can:reservations.manage` and `transportation` route middleware authorize this request.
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
        return [
            'charge_type' => ['required', Rule::enum(TransportChargeType::class)],
            'transport_route_id' => ['nullable', 'integer'],
            'transport_departure_id' => ['nullable', 'integer'],
            'boat_sailing_id' => ['nullable', 'integer'],
            'time' => ['nullable', 'date_format:H:i'],
            'flight_number' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9 ]+$/'],
            'bags' => ['nullable', 'integer', 'min:0', 'max:99'],
            'note' => ['nullable', 'string', 'max:200'],
            'part' => ['nullable', 'integer', 'min:1', 'max:'.SetTransportLeg::MAX_PARTS],
            'handover_note' => ['nullable', 'string', 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['flight_number.regex' => __('Use letters and numbers only, such as AK 6231.')];
    }

    public function toLegData(TransportMode $mode, TransportDirection $direction): TransportLegData
    {
        return TransportLegData::fromInput($this->validated(), $mode, $direction);
    }
}
