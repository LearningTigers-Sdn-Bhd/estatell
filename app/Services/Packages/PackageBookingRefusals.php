<?php

namespace App\Services\Packages;

use App\Actions\Facilities\FacilityBookingResult;
use App\Actions\Packages\PackageBookingResult;
use App\Actions\Reservations\BookingResult;
use App\Services\Facilities\FacilityBookingRefusals;
use App\Services\Reservations\ReservationRefusals;

/**
 * Turns a refusal of `CreatePackageBooking` (a trip booking) into one form error: keyed by the stay (`legs.{n}`), the package
 * (`rate_plan_id`), the price (`override_reason`, or `legs.{n}.override_reason` for a paid stay), an activity (`activities.{n}`), a day trip (`day_trips.{n}`) or `form`.
 */
class PackageBookingRefusals
{
    public function __construct(private ReservationRefusals $reservationRefusals, private FacilityBookingRefusals $facilityRefusals, private DayTripRefusals $dayTripRefusals) {}

    /**
     * @return array<string, string>
     */
    public function errors(PackageBookingResult $result): array
    {
        if ($result->dayTrip !== null) {
            return ['day_trips.'.$result->dayTripIndex => (string) current($this->dayTripRefusals->errors($result->dayTrip))];
        }

        $booking = $result->booking;

        if ($booking?->activityIndex !== null) {
            return ['activities.'.$booking->activityIndex => $this->facilityRefusals->message(FacilityBookingResult::refused((string) $booking->refusal, $booking->activityName))];
        }

        $message = match ($result->refusal) {
            PackageBookingResult::REFUSAL_PACKAGE_NOT_FOUND => __('Pick a package of this lodge.'),
            PackageBookingResult::REFUSAL_SELLER_LEG_REQUIRED => __('Include exactly one stay at this lodge.'),
            PackageBookingResult::REFUSAL_LEGS_OVERLAP => __('Stays of a trip cannot overlap. Change the dates.'),
            PackageBookingResult::REFUSAL_LINES_REQUIRED => __('Add at least one room.'),
            PackageBookingResult::REFUSAL_HOTEL_NAME_REQUIRED => __('Enter the hotel name.'),
            PackageBookingResult::REFUSAL_PARTNER_NOT_IN_PACKAGE => __('This lodge is not part of the package. Check the package itinerary in Settings.'),
            PackageBookingResult::REFUSAL_PARTNER_ACCESS_DENIED => __('You cannot book at this lodge. Ask its owner for access with Manage reservations.'),
            PackageBookingResult::REFUSAL_PARTNER_SOURCE_MISSING => __('This lodge has no active Direct booking source. Add one in its Settings first.'),
            PackageBookingResult::REFUSAL_TRIP_LODGE_MISSING => __('Include a stay at this lodge, or start the trip from the other lodge.'),
            PackageBookingResult::REFUSAL_RATE_PLAN_REQUIRED => __('Pick a rate plan.'),
            PackageBookingResult::REFUSAL_STAY_PLAN_INVALID => __('Pick an active rate plan of this lodge.'),
            PackageBookingResult::REFUSAL_TRIP_SUPPLIERS_DIFFER => __('These lodges are different companies, so they cannot share one invoice. Book them separately.'),
            PackageBookingResult::REFUSAL_TRIP_INVOICE_ISSUED => __('The trip invoice is issued. Reopen it on the Trip card before you add a stay.'),
            PackageBookingResult::REFUSAL_RESERVATION_NOT_LIVE => __('This booking has no live rooms to copy. Book the stay as a new trip.'),
            PackageBookingResult::REFUSAL_ROOM_TOO_SMALL => __('The guests do not fit in one room of this type. Pick a bigger room type, or book the stay as a new trip.'),
            BookingResult::REFUSAL_REASON_REQUIRED => $result->legIndex === null ? __('Say why the package price changed.') : __('Say why the price changed.'),
            default => (string) (current($this->reservationRefusals->errors((string) $result->refusal, $booking?->date, false, $result->detail)) ?: __('The package could not be booked.')),
        };

        return match (true) {
            $result->refusal === BookingResult::REFUSAL_REASON_REQUIRED => [($result->legIndex === null ? '' : 'legs.'.$result->legIndex.'.').'override_reason' => $message],
            $result->refusal === PackageBookingResult::REFUSAL_PACKAGE_NOT_FOUND => ['rate_plan_id' => $message],
            $result->legIndex !== null => ['legs.'.$result->legIndex => $message],
            default => ['form' => $message],
        };
    }
}
