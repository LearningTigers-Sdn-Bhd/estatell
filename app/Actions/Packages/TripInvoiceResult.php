<?php

namespace App\Actions\Packages;

use App\Models\Trip;

/**
 * What `IssueTripInvoice` and `ReopenTripInvoice` return: the trip, or a refusal code. `trip_folios_open` also names
 * the open folios as "Lodge · folio number", and `day_trip_uncharged` the day trips.
 */
class TripInvoiceResult
{
    public const REFUSAL_NOT_IN_TRIP = 'not_in_trip';

    public const REFUSAL_ALREADY_ISSUED = 'trip_invoice_issued';

    public const REFUSAL_NOT_ISSUED = 'trip_invoice_not_issued';

    public const REFUSAL_FOLIOS_OPEN = 'trip_folios_open';

    public const REFUSAL_NOTHING_TO_INVOICE = 'trip_nothing_to_invoice';

    public const REFUSAL_ACCESS_DENIED = 'trip_invoice_access_denied';

    public const REFUSAL_HAS_AR_INVOICE = 'trip_has_ar_invoice';

    public const REFUSAL_DAY_TRIP_UNCHARGED = 'day_trip_uncharged';

    /**
     * @param  list<string>  $folios
     */
    private function __construct(
        public readonly ?Trip $trip,
        public readonly ?string $refusal,
        public readonly array $folios = [],
        public readonly ?string $lodgeName = null,
    ) {}

    public static function done(Trip $trip): self
    {
        return new self($trip, null);
    }

    /**
     * @param  list<string>  $folios
     */
    public static function refused(string $refusal, array $folios = [], ?string $lodgeName = null): self
    {
        return new self(null, $refusal, $folios, $lodgeName);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
