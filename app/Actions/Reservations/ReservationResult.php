<?php

namespace App\Actions\Reservations;

use App\Models\Reservation;
use App\Models\ReservationUnit;
use Carbon\CarbonInterface;

/**
 * What `CreateReservation` and `AddUnit` return: the saved reservation, or a refusal code with the line and night that
 * caused it. The `RateQuote` refusal codes are passed through as they are. `unitsWithPostedRoomLines` lists the units
 * whose posted room lines stay on their own folio because a billing mode routing rule now sends room charges to the
 * Master folio (see `SyncRoutingRules`), and `unitAdvances` the Advance money left on those units' own folios (amount
 * by unit id). Only `AddUnit`, `UpdateReservationCompany` and `UpdateBookingDetails` fill them. `unit` is the unit `AddUnit` added.
 */
class ReservationResult
{
    public const REFUSAL_UNITS_REQUIRED = 'units_required';

    public const REFUSAL_BOOKER_NOT_FOUND = 'booker_not_found';

    public const REFUSAL_ROOM_TYPE_NOT_FOUND = 'room_type_not_found';

    public const REFUSAL_RATE_PLAN_NOT_LINKED = 'rate_plan_not_linked';

    /** The plan's pricing type changed while the stay was being booked. */
    public const REFUSAL_RATE_PLAN_CHANGED = 'rate_plan_changed';

    public const REFUSAL_INVALID_STAY = 'invalid_stay';

    public const REFUSAL_ARRIVAL_IN_PAST = 'arrival_in_past';

    public const REFUSAL_ADULTS_REQUIRED = 'adults_required';

    public const REFUSAL_CHILD_AGE_INVALID = 'child_age_invalid';

    public const REFUSAL_DISCOUNT_NOT_ALLOWED = 'discount_not_allowed';

    public const REFUSAL_RESTRICTED = 'restricted';

    public const REFUSAL_RESTRICTION_OVERRIDE_NOT_ALLOWED = 'restriction_override_not_allowed';

    public const REFUSAL_NOT_AVAILABLE = 'not_available';

    public const REFUSAL_OVERRIDE_REASON_REQUIRED = 'override_reason_required';

    public const REFUSAL_OVERRIDE_INVALID = 'override_invalid';

    public const REFUSAL_AMOUNT_REQUIRED = 'amount_required';

    public const REFUSAL_RESERVATION_CLOSED = 'reservation_closed';

    public const REFUSAL_COMPANY_NOT_AVAILABLE = 'company_not_available';

    public const REFUSAL_BOOKING_SOURCE_NOT_AVAILABLE = 'booking_source_not_available';

    /** The booking came from the Booking Engine or the channel manager, so its source stays. */
    public const REFUSAL_BOOKING_SOURCE_LOCKED = 'booking_source_locked';

    /** The channel manager gave the reference. */
    public const REFUSAL_EXTERNAL_REFERENCE_LOCKED = 'external_reference_locked';

    /** The reservation is closed, so its company stays. */
    public const REFUSAL_COMPANY_LOCKED = 'company_locked';

    /** A Company / Travel agent source needs a company. */
    public const REFUSAL_COMPANY_REQUIRED = 'company_required';

    public const REFUSAL_RATE_PLAN_NOT_LINKED_TO_COMPANY = 'rate_plan_not_linked_to_company';

    public const REFUSAL_COMPANY_PLAN_CONFLICT = 'company_plan_conflict';

    public const REFUSAL_COMPANY_TRIP_CONFLICT = 'company_trip_conflict';

    public const REFUSAL_ROOMS_BELOW_MIN = 'rooms_below_min';

    public const REFUSAL_ROOMS_ABOVE_MAX = 'rooms_above_max';

    public const REFUSAL_CREDIT_LIMIT_EXCEEDED = 'credit_limit_exceeded';

    public const REFUSAL_MASTER_HAS_PAYMENTS = 'master_has_payments';

    public const REFUSAL_MASTER_HAS_AR_INVOICE = 'master_has_ar_invoice';

    public const REFUSAL_STAY_TYPE_MISMATCH = 'stay_type_mismatch';

    public const REFUSAL_STAY_TYPES_MIXED = 'stay_types_mixed';

    public const REFUSAL_DAY_USE_NOT_FOR_CHANNEL = 'day_use_not_for_channel';

    public const REFUSAL_OUTSIDE_SOLD_BETWEEN = 'outside_sold_between';

    public const REFUSAL_START_TIME_INVALID = 'start_time_invalid';

    public const REFUSAL_ROOM_REQUIRED = 'room_required';

    public const REFUSAL_SALES_PERSON_NOT_AVAILABLE = 'sales_person_not_available';

    public const REFUSAL_MARKET_SEGMENT_NOT_AVAILABLE = 'market_segment_not_available';

    /** A whole-dorm line names a room that is not an active dorm of the line's room type. */
    public const REFUSAL_WHOLE_ROOM_NOT_FOUND = 'whole_room_not_found';

    /** A whole-dorm line's dorm has a bed that is booked or blocked on a night of the stay. */
    public const REFUSAL_WHOLE_ROOM_NOT_FREE = 'whole_room_not_free';

    private function __construct(
        public readonly ?Reservation $reservation,
        public readonly ?string $refusal,
        public readonly ?int $lineIndex,
        public readonly ?CarbonInterface $date,
        /** @var list<int> */
        public readonly array $unitsWithPostedRoomLines = [],
        /** The amount held (`master_has_payments`), the invoice number (`master_has_ar_invoice`) or the staff message naming the priced guest ranges (`package_price_missing`). */
        public readonly ?string $detail = null,
        /** @var array<int, string> */
        public readonly array $unitAdvances = [],
        /** The leg (`boat.in`, `road.out`) that refused the unit, so the form shows the error under it. */
        public readonly ?string $leg = null,
        public readonly ?ReservationUnit $unit = null,
    ) {}

    /**
     * @param  list<int>  $unitsWithPostedRoomLines
     * @param  array<int, string>  $unitAdvances
     */
    public static function created(Reservation $reservation, array $unitsWithPostedRoomLines = [], array $unitAdvances = [], ?ReservationUnit $unit = null): self
    {
        return new self($reservation, null, null, null, $unitsWithPostedRoomLines, null, $unitAdvances, unit: $unit);
    }

    public static function refused(string $refusal, ?int $lineIndex = null, ?CarbonInterface $date = null, ?string $detail = null, ?string $leg = null): self
    {
        return new self(null, $refusal, $lineIndex, $date, [], $detail, [], $leg);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
