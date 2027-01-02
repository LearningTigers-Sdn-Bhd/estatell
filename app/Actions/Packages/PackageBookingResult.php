<?php

namespace App\Actions\Packages;

use App\Actions\Reservations\BookingResult;
use App\Models\Reservation;

/**
 * What `CreatePackageBooking` returns: the lead reservation (the trip lodge's first stay), the package seller (null for a
 * trip without a package), and the other reservations of the trip (partner stays and paid stays, the lead left out), or a refusal. `legIndex`
 * names the stay that was refused and `lineIndex` its line. A refusal of `CreateBooking` keeps that result in `booking`, and one of `AddDayTrip` in `dayTrip` with its position. `detail` is
 * the staff message naming the priced guest ranges (`package_price_missing`).
 */
class PackageBookingResult
{
    public const string REFUSAL_PACKAGE_NOT_FOUND = 'package_not_found';

    public const string REFUSAL_SELLER_LEG_REQUIRED = 'seller_leg_required';

    public const string REFUSAL_LEGS_OVERLAP = 'legs_overlap';

    public const string REFUSAL_LINES_REQUIRED = 'lines_required';

    public const string REFUSAL_HOTEL_NAME_REQUIRED = 'hotel_name_required';

    public const string REFUSAL_PARTNER_NOT_IN_PACKAGE = 'partner_not_in_package';

    public const string REFUSAL_PARTNER_ACCESS_DENIED = 'partner_access_denied';

    public const string REFUSAL_PARTNER_SOURCE_MISSING = 'partner_source_missing';

    public const string REFUSAL_TRIP_LODGE_MISSING = 'trip_lodge_missing';

    public const string REFUSAL_RATE_PLAN_REQUIRED = 'rate_plan_required';

    public const string REFUSAL_STAY_PLAN_INVALID = 'stay_plan_invalid';

    public const string REFUSAL_TRIP_SUPPLIERS_DIFFER = 'trip_suppliers_differ';

    public const string REFUSAL_RESERVATION_NOT_LIVE = 'reservation_not_live';

    public const string REFUSAL_TRIP_INVOICE_ISSUED = 'trip_invoice_issued';

    public const string REFUSAL_ROOM_TOO_SMALL = 'trip_room_too_small';

    /**
     * @param  list<Reservation>  $partners
     * @param  list<Reservation>  $stays
     */
    private function __construct(
        public readonly ?Reservation $seller,
        public readonly array $partners,
        public readonly ?string $refusal,
        public readonly ?int $legIndex,
        public readonly ?int $lineIndex,
        public readonly ?BookingResult $booking = null,
        public readonly ?Reservation $lead = null,
        public readonly array $stays = [],
        public readonly ?string $detail = null,
        public readonly ?DayTripResult $dayTrip = null,
        public readonly ?int $dayTripIndex = null,
    ) {}

    /**
     * @param  list<Reservation>  $partners
     * @param  list<Reservation>  $stays
     */
    public static function created(?Reservation $seller, array $partners, Reservation $lead, array $stays = []): self
    {
        return new self($seller, $partners, null, null, null, null, $lead, $stays);
    }

    public static function refused(string $refusal, ?int $legIndex = null, ?int $lineIndex = null, ?string $detail = null): self
    {
        return new self(null, [], $refusal, $legIndex, $lineIndex, detail: $detail);
    }

    public static function fromBooking(BookingResult $booking, int $legIndex): self
    {
        return new self(null, [], $booking->refusal, $legIndex, $booking->lineIndex, $booking, detail: $booking->detail);
    }

    public static function fromDayTrip(DayTripResult $dayTrip, int $index): self
    {
        return new self(null, [], (string) $dayTrip->refusal, null, null, dayTrip: $dayTrip, dayTripIndex: $index);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
