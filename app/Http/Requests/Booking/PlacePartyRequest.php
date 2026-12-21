<?php

namespace App\Http\Requests\Booking;

use App\Data\BookingEngine\ChosenRoomData;
use App\Services\Guests\CountryOptions;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * A stay with the whole party, and the rooms the guest chose so far. See docs/29-booking-engine/02-api.md#party-placement.
 */
class PlacePartyRequest extends StayRequest
{
    private const int MAX_ROOMS = 50;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'nationality' => ['nullable', Rule::in(app(CountryOptions::class)->codes())],
            'rooms' => ['nullable', 'array', 'max:'.self::MAX_ROOMS],
            'rooms.*.room_type_id' => ['required', 'integer'],
            'rooms.*.rate_plan_id' => ['required', 'integer'],
            'rooms.*.quantity' => ['required', 'integer', 'min:1', 'max:'.self::MAX_ROOMS],
        ];
    }

    /**
     * @return list<ChosenRoomData>
     */
    public function rooms(): array
    {
        return array_map(fn (array $room): ChosenRoomData => new ChosenRoomData(
            (int) $room['room_type_id'],
            (int) $room['rate_plan_id'],
            (int) $room['quantity'],
        ), array_values((array) $this->input('rooms', [])));
    }
}
