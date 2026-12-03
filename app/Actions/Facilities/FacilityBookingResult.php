<?php

namespace App\Actions\Facilities;

use App\Models\FacilityBooking;

/**
 * The outcome of a facility booking Action, and of the event Actions that check bookings. A refusal names its code
 * and, when it is about one facility, that facility's name for the message.
 * See docs/33-facilities/04-facility-bookings.md#actions.
 */
final class FacilityBookingResult
{
    public const string REFUSAL_FULL = 'facility_full';

    public const string REFUSAL_INACTIVE = 'facility_inactive';

    public const string REFUSAL_SESSION_NOT_FOUND = 'facility_session_not_found';

    public const string REFUSAL_FOLIO_NOT_OPEN = 'folio_not_open';

    public const string REFUSAL_OUTSIDE_EVENT = 'booking_outside_event';

    public const string REFUSAL_EVENT_NOT_OPEN = 'event_not_open';

    public const string REFUSAL_EVENT_NOT_TENTATIVE = 'event_not_tentative';

    public const string REFUSAL_BOOKING_CANCELLED = 'facility_booking_cancelled';

    public const string REFUSAL_RESERVATION_NOT_LIVE = 'reservation_not_live';

    public const string REFUSAL_FOLIO_NOT_OF_OWNER = 'folio_not_of_owner';

    public const string REFUSAL_POSTED = 'facility_booking_posted';

    public const string REFUSAL_TENTATIVE = 'facility_booking_tentative';

    public const string REFUSAL_CHARGED_BY_HAND = 'facility_charged_by_hand';

    /** A private booking of a facility that has no private price, or is booked by item. */
    public const string REFUSAL_PRIVATE_NOT_OFFERED = 'facility_private_not_offered';

    /** A package activity from the booking form that no plan of the booking suggests, or a date outside that stay. */
    public const string REFUSAL_NOT_IN_PACKAGE = 'activity_not_in_package';

    /** Not an active day package of the property. */
    public const string REFUSAL_TOUR_NOT_FOUND = 'tour_not_found';

    /** The day package names no facility, so it has nowhere to take places. */
    public const string REFUSAL_TOUR_FACILITY_MISSING = 'tour_facility_missing';

    /** The day package has no price for the date or the party. */
    public const string REFUSAL_TOUR_PRICE_MISSING = 'tour_price_missing';

    /** The day package is not open to the payer's company (an agent package). */
    public const string REFUSAL_TOUR_NOT_FOR_COMPANY = 'tour_not_for_company';

    /** A changed tour price needs a reason. */
    public const string REFUSAL_TOUR_REASON_REQUIRED = 'tour_reason_required';

    private function __construct(
        public readonly ?FacilityBooking $booking,
        public readonly ?string $refusal,
        public readonly ?string $facilityName,
    ) {}

    public static function done(?FacilityBooking $booking = null): self
    {
        return new self($booking, null, null);
    }

    public static function refused(string $refusal, ?string $facilityName = null): self
    {
        return new self(null, $refusal, $facilityName);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
