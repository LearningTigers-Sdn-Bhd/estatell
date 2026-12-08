<?php

namespace App\Data\Reservations;

use App\Enums\RemarkKind;
use App\Enums\ReservationGrouping;
use App\Enums\ReservationStatus;
use App\Enums\ReservationViewRule;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * The filters and sort of the reservations list: the open view's with the URL's, read once by
 * `ReservationDirectory::filters()`. The list page and the Reservations report both run the list query with it, so they
 * keep the same reservations in the same order.
 *
 * `rule` is the view's rule. `statuses` (empty for every status) applies only to the All rule. `sources`,
 * `companies`, `salesPeople` and `marketSegments` (ids) each keep a reservation with any of them, and `remarks` one with
 * any of the kinds; empty keeps every reservation. `stayMode` is `default` (the view's dates), `all` or `custom`, and `stayFrom` and `stayTo` are `Y-m-d` or null for an open end; the Arrivals
 * and Departures rules carry their one date in both. `everyone` is their Everyone mode. `sort` is a list sort name with
 * a leading `-` for descending. `groupBy` heads the list page. See docs/12-reservations/18-list-views.md.
 */
class ReservationListFiltersData extends Data
{
    /**
     * @param  list<ReservationStatus>  $statuses
     * @param  list<int>  $sources
     * @param  list<int>  $companies
     * @param  list<int>  $salesPeople
     * @param  list<int>  $marketSegments
     * @param  list<RemarkKind>  $remarks
     */
    public function __construct(
        public ReservationViewRule $rule = ReservationViewRule::All,
        public array $statuses = [],
        public array $sources = [],
        public array $companies = [],
        public array $salesPeople = [],
        public array $marketSegments = [],
        public ?string $search = null,
        public array $remarks = [],
        public string $stayMode = 'all',
        public ?string $stayFrom = null,
        public ?string $stayTo = null,
        public bool $everyone = false,
        public string $sort = 'arrival',
        public ReservationGrouping $groupBy = ReservationGrouping::None,
    ) {}

    /**
     * The same filters with the stay dates moved by the days given, for a property whose business date is that many days
     * later (`ReservationListScope`). An open end stays open.
     */
    public function shifted(int $days): self
    {
        if ($days === 0) {
            return $this;
        }

        $move = fn (?string $date): ?string => $date === null ? null : CarbonImmutable::parse($date)->addDays($days)->toDateString();
        $copy = clone $this;
        $copy->stayFrom = $move($this->stayFrom);
        $copy->stayTo = $move($this->stayTo);

        return $copy;
    }

    /**
     * The same filters with the stay set to the range given, both dates included. A report reads its date range this way.
     */
    public function withStay(string $from, string $to): self
    {
        return new self(
            rule: $this->rule,
            statuses: $this->statuses,
            sources: $this->sources,
            companies: $this->companies,
            salesPeople: $this->salesPeople,
            marketSegments: $this->marketSegments,
            search: $this->search,
            remarks: $this->remarks,
            stayMode: 'custom',
            stayFrom: $from,
            stayTo: $to,
            everyone: $this->everyone,
            sort: $this->sort,
            groupBy: $this->groupBy,
        );
    }
}
