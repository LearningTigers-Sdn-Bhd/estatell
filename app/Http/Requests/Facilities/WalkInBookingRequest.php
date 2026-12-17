<?php

namespace App\Http\Requests\Facilities;

use App\Http\Requests\Guests\GuestProfileRules;
use App\Models\Property;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;

/**
 * Book for a walk-in: the Book activity or facility fields without an owner or Charge to, and the walk-in's name and
 * phone (`guest.full_name`, `guest.phone`). The `can:facilities.book`, `can:events.manage` and `can:guests.manage`
 * route middleware authorize it, because it makes a non-room reservation and a guest.
 * See docs/33-facilities/04-facility-bookings.md#walk-in.
 */
class WalkInBookingRequest extends FacilityBookingRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...Arr::except(parent::rules(), ['event_id', 'reservation_id', 'charge_to']),
            'guest' => ['required', 'array'],
            'guest.full_name' => ['required', 'string', 'max:150'],
            'guest.phone' => GuestProfileRules::for($this->phoneRegion())['phone'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'guest.full_name.required' => __('Enter the guest\'s name.'),
        ];
    }

    /**
     * The walk-in's name and phone, the phone in E.164, as `BookWalkIn` takes them.
     *
     * @return array<string, mixed>
     */
    public function guestProfile(): array
    {
        /** @var array<string, mixed> $guest */
        $guest = $this->validated('guest');

        return GuestProfileRules::attributes(Arr::only($guest, ['full_name', 'phone']), $this->phoneRegion());
    }

    private function phoneRegion(): string
    {
        $property = $this->route('property');

        return $property instanceof Property ? ($property->country_code ?? 'MY') : 'MY';
    }
}
