<?php

namespace App\Data\Reports;

use App\Data\Reservations\ReservationListFiltersData;
use App\Enums\ChargeBucket;
use App\Enums\FacilityBookingOwner;
use App\Enums\FacilityKind;
use App\Enums\PaymentDateBasis;
use App\Enums\ReportGroup;
use App\Enums\TransportDirection;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * The checked filters of a report: the first and last date (`Y-m-d`, both included) and the extra filters that only
 * some reports take. `group` is set only for a report that groups its rows (Revenue, Tax) and `code` only for a report
 * that filters by transaction code (Folio ledger). `staff` (a user id), `refundsOnly` and `dateBasis` are set only for Payments, `foreignOnly` only for the Police report, and `direction` (or `bothDirections`, Boat in and Boat out together) and `boatGroup` only for the Boat manifest. `boatGroup`
 * `scheduled` keeps the scheduled boats and the units with no boat set, `other` keeps Charter and Own boat, and null keeps all (the
 * Boat Trips board tabs).
 * `boatNotSet` (units with no trip in their direction) is set only for Arrivals and Departures when the property uses boats.
 * `bucket` is set only for Daily report › Charges. `search` (a receipt, invoice, folio or booking number, or a name) is set
 * only for the reports with `ReportKey::hasSearch()`.
 * `facilityIds` (empty for every facility) and `facilityStatuses` (booking status values, empty for Tentative and
 * Confirmed) are set only for Facility bookings, with `facilityKind` (the open tab: activities or facilities, null for
 * All) and `facilityBookingOwner` (room or non-room reservations, null for both).
 * `reservationList` (the tab, filters and sort of the reservations list) is set only for Reservations; there `from` and
 * `to` are the stay filter.
 */
class ReportFilters extends Data
{
    public function __construct(
        public string $from,
        public string $to,
        public ?ReportGroup $group = null,
        public ?string $code = null,
        public ?int $staff = null,
        public bool $refundsOnly = false,
        public bool $foreignOnly = false,
        public ?TransportDirection $direction = null,
        public ?ChargeBucket $bucket = null,
        public ?string $search = null,
        public bool $bothDirections = false,
        public bool $boatNotSet = false,
        public PaymentDateBasis $dateBasis = PaymentDateBasis::Posted,
        public ?string $boatGroup = null,
        /** @var list<int> */
        public array $facilityIds = [],
        /** @var list<string> */
        public array $facilityStatuses = [],
        public ?FacilityKind $facilityKind = null,
        public ?FacilityBookingOwner $facilityBookingOwner = null,
        public ?ReservationListFiltersData $reservationList = null,
    ) {}

    /**
     * The number of days in the range, counting both ends.
     */
    public function days(): int
    {
        return (int) CarbonImmutable::parse($this->from)->diffInDays(CarbonImmutable::parse($this->to)) + 1;
    }

    /**
     * The first date of a range of at most `$maxDays` days that ends on `to`: `from` when the range is short enough,
     * else `to` minus `$maxDays - 1` days. A link from a longer range to a shorter report uses it.
     */
    public function clampedFrom(int $maxDays): string
    {
        return $this->days() > $maxDays
            ? CarbonImmutable::parse($this->to)->subDays($maxDays - 1)->toDateString()
            : $this->from;
    }

    /**
     * The filters that go back into the page URL, the exports and the layout preview, without the sort or the page.
     * A one-date report keeps its single `date`.
     *
     * @return array<string, string>
     */
    public function query(bool $isOneDate): array
    {
        return [
            ...($isOneDate ? ['date' => $this->from] : ['from' => $this->from, 'to' => $this->to]),
            ...($this->group === null ? [] : ['group' => $this->group->value]),
            ...($this->code === null ? [] : ['code' => $this->code]),
            ...($this->staff === null ? [] : ['staff' => (string) $this->staff]),
            ...($this->refundsOnly ? ['refunds' => '1'] : []),
            ...($this->dateBasis === PaymentDateBasis::Received ? ['dates' => PaymentDateBasis::Received->value] : []),
            ...($this->foreignOnly ? ['foreign' => '1'] : []),
            ...($this->bothDirections ? ['direction' => 'both'] : ($this->direction === null ? [] : ['direction' => $this->direction->value])),
            ...($this->bucket === null ? [] : ['bucket' => $this->bucket->value]),
            ...($this->search === null ? [] : ['search' => $this->search]),
            ...($this->boatNotSet ? ['no_boat' => '1'] : []),
            ...($this->boatGroup === null ? [] : ['boat_group' => $this->boatGroup]),
            ...($this->facilityIds === [] ? [] : ['facilities' => implode(',', $this->facilityIds)]),
            ...($this->facilityStatuses === [] ? [] : ['statuses' => implode(',', $this->facilityStatuses)]),
        ];
    }
}
