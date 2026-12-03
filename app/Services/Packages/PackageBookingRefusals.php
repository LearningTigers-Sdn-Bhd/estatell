<?php

namespace App\Services\Packages;

use App\Actions\Facilities\FacilityBookingResult;
use App\Actions\Packages\PackageBookingResult;
use App\Actions\Reservations\BookingResult;
use App\Services\Facilities\FacilityBookingRefusals;
use App\Services\Reservations\ReservationRefusals;

/**
 * Turns a refusal of `CreatePackageBooking` into one form error: keyed by the stay (`legs.{n}`), the package
 * (`rate_plan_id`), the price (`override_reason`), an activity (`activities.{n}`) or `form`.
 */
class PackageBookingRefusals
{
    public function __construct(private ReservationRefusals $reservationRefusals, private FacilityBookingRefusals $facilityRefusals) {}

    /**
     * @return array<string, string>
     */
    public function errors(PackageBookingResult $result): array
    {
        $booking = $result->booking;

        if ($booking?->activityIndex !== null) {
            return ['activities.'.$booking->activityIndex => $this->facilityRefusals->message(FacilityBookingResult::refused((string) $booking->refusal, $booking->activityName))];
        }

        $message = match ($result->refusal) {
            PackageBookingResult::REFUSAL_PACKAGE_NOT_FOUND => __('Pick a package of this lodge.'),
            PackageBookingResult::REFUSAL_SELLER_LEG_REQUIRED => __('Include exactly one stay at this lodge.'),
            PackageBookingResult::REFUSAL_LEGS_OVERLAP => __('Each stay must start on or after the day the one before it ends.'),
            PackageBookingResult::REFUSAL_LINES_REQUIRED => __('Add at least one room.'),
            PackageBookingResult::REFUSAL_HOTEL_NAME_REQUIRED => __('Enter the hotel name.'),
            PackageBookingResult::REFUSAL_PARTNER_NOT_IN_PACKAGE => __('This lodge is not part of the package. Check the package itinerary in Settings.'),
            PackageBookingResult::REFUSAL_PARTNER_ACCESS_DENIED => __('You cannot book at this lodge. Ask its owner for access with Manage reservations.'),
            PackageBookingResult::REFUSAL_PARTNER_SOURCE_MISSING => __('This lodge has no active Direct booking source. Add one in its Settings first.'),
            BookingResult::REFUSAL_REASON_REQUIRED => __('Say why the package price changed.'),
            default => (string) (current($this->reservationRefusals->errors((string) $result->refusal, $booking?->date, false)) ?: __('The package could not be booked.')),
        };

        return match (true) {
            $result->refusal === BookingResult::REFUSAL_REASON_REQUIRED => ['override_reason' => $message],
            $result->refusal === PackageBookingResult::REFUSAL_PACKAGE_NOT_FOUND => ['rate_plan_id' => $message],
            $result->legIndex !== null => ['legs.'.$result->legIndex => $message],
            default => ['form' => $message],
        };
    }
}
