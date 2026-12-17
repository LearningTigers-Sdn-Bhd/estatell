<?php

namespace App\Actions\Facilities;

use App\Actions\Events\CreateEvent;
use App\Actions\Events\CreateEventResult;
use App\Data\Facilities\FacilityBookingInputData;
use App\Enums\EventStatus;
use App\Models\Property;
use App\Models\User;

class BookWalkIn
{
    public function __construct(private CreateEvent $createEvent) {}

    /**
     * Book an activity or facility for a walk-in: one save makes a new guest from the typed name and phone, a Confirmed
     * non-room reservation (an event) named after the guest on the booking's date, its folio, and the booking, which is
     * charged to that folio. Every refusal of `BookFacility` rolls it all back, the event number included.
     * See docs/33-facilities/04-facility-bookings.md#walk-in.
     *
     * @param  array<string, mixed>  $guestProfile  The validated name and phone, the phone in E.164.
     */
    public function __invoke(Property $property, User $actor, array $guestProfile, FacilityBookingInputData $booking): CreateEventResult
    {
        return $this->createEvent->withBookings($property, $actor, [
            'name' => (string) $guestProfile['full_name'],
            'payer_guest_id' => null,
            'payer_company_id' => null,
            'guest' => ['guest_id' => null, 'profile' => $guestProfile, 'update_profile' => false, 'identity' => null],
            'starts_on' => $booking->bookingDate,
            'ends_on' => $booking->bookingDate,
            'status' => EventStatus::Confirmed,
            'notes' => null,
        ], [$booking]);
    }
}
