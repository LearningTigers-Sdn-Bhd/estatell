<?php

namespace App\Http\Requests\Reservations;

use App\Data\Boats\BoatTripData;
use App\Enums\BoatMode;
use App\Enums\TransportDirection;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BoatTripRequest extends FormRequest
{
    /**
     * The `can:reservations.manage` route middleware authorizes this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Only the shape is checked here. `SetBoatTrip` checks the unit, the departure and the time, and refuses with a code.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'mode' => ['required', Rule::enum(BoatMode::class)],
            'boat_departure_id' => ['required_if:mode,'.BoatMode::Scheduled->value, 'integer'],
            'boat_sailing_id' => ['nullable', 'integer'],
            'time' => ['nullable', 'date_format:H:i'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * The trip as staff set it. A scheduled trip keeps no time, and a charter or own boat trip keeps no departure.
     */
    public function toTripData(TransportDirection $direction): BoatTripData
    {
        return BoatTripData::fromInput([
            'mode' => $this->string('mode')->toString(),
            'boat_departure_id' => $this->input('boat_departure_id'),
            ...($this->has('boat_sailing_id') ? ['boat_sailing_id' => $this->input('boat_sailing_id')] : []),
            'time' => $this->input('time'),
            'note' => $this->input('note'),
        ], $direction);
    }
}
