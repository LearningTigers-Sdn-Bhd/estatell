<?php

namespace App\Http\Requests\Facilities;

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
    use ReadsWalkInGuest;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [...Arr::except(parent::rules(), ['event_id', 'reservation_id', 'charge_to']), ...$this->guestRules()];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [...parent::messages(), ...$this->guestMessages()];
    }
}
