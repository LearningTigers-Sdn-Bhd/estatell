<?php

namespace App\Actions\Packages;

use App\Actions\Reservations\BookingResult;
use App\Models\Reservation;

/**
 * What `CreatePackageBooking` returns: the selling reservation and the partner reservations, or a refusal. `legIndex`
 * names the stay that was refused and `lineIndex` its line. A refusal of `CreateBooking` keeps that result in `booking`.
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

    /**
     * @param  list<Reservation>  $partners
     */
    private function __construct(
        public readonly ?Reservation $seller,
        public readonly array $partners,
        public readonly ?string $refusal,
        public readonly ?int $legIndex,
        public readonly ?int $lineIndex,
        public readonly ?BookingResult $booking = null,
    ) {}

    /**
     * @param  list<Reservation>  $partners
     */
    public static function created(Reservation $seller, array $partners): self
    {
        return new self($seller, $partners, null, null, null);
    }

    public static function refused(string $refusal, ?int $legIndex = null, ?int $lineIndex = null): self
    {
        return new self(null, [], $refusal, $legIndex, $lineIndex);
    }

    public static function fromBooking(BookingResult $booking, int $legIndex): self
    {
        return new self(null, [], $booking->refusal, $legIndex, $booking->lineIndex, $booking);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
