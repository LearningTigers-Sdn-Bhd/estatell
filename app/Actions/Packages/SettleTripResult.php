<?php

namespace App\Actions\Packages;

use App\Models\ArInvoice;

/**
 * What `SettleTripToCityLedger` returns: the one AR invoice of the trip, or a refusal code. A refusal from a folio
 * step (`CloseFolio`, `SettleToCityLedger`) keeps its own code and rooms and names the lodge and folio in `folioName`.
 * `trip_folios_open` and `trip_folio_in_credit` name their folios in `folios`, and `day_trip_uncharged` its day trips.
 */
class SettleTripResult
{
    public const REFUSAL_NOT_IN_TRIP = 'not_in_trip';

    public const REFUSAL_ALREADY_SETTLED = 'trip_already_settled';

    public const REFUSAL_INVOICE_ISSUED = 'trip_invoice_issued';

    public const REFUSAL_NO_COMPANY_FOLIO = 'trip_no_company_folio';

    public const REFUSAL_ACCESS_DENIED = 'trip_settle_access_denied';

    public const REFUSAL_FOLIOS_OPEN = 'trip_folios_open';

    public const REFUSAL_FOLIO_IN_CREDIT = 'trip_folio_in_credit';

    public const REFUSAL_NO_BUSINESS_DATE = 'trip_no_business_date';

    public const REFUSAL_CODE_MISSING = 'trip_settlement_code_missing';

    public const REFUSAL_DAY_TRIP_UNCHARGED = 'day_trip_uncharged';

    /**
     * @param  list<string>  $folios
     * @param  list<string>  $rooms
     */
    private function __construct(
        public readonly ?ArInvoice $arInvoice,
        public readonly ?string $refusal,
        public readonly array $folios = [],
        public readonly ?string $lodgeName = null,
        public readonly ?string $folioName = null,
        public readonly array $rooms = [],
    ) {}

    public static function done(ArInvoice $arInvoice): self
    {
        return new self($arInvoice, null);
    }

    /**
     * @param  list<string>  $folios
     * @param  list<string>  $rooms
     */
    public static function refused(string $refusal, array $folios = [], ?string $lodgeName = null, ?string $folioName = null, array $rooms = []): self
    {
        return new self(null, $refusal, $folios, $lodgeName, $folioName, $rooms);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
