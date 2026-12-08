<?php

namespace App\Data\Reservations;

use App\Enums\RemarkKind;
use App\Enums\ReservationStatus;
use Spatie\LaravelData\Data;

/**
 * The filters and sort of the reservations list, read once from the URL by `ReservationDirectory::filters()`. The list
 * page and the Reservations report both run the list query with it, so they keep the same reservations in the same order.
 *
 * `tab` is empty for All, a movement value (`arrivals`, `departures`), `in_house` or `dietary`. `statuses` (empty for
 * every status) applies only on All. `stayMode` is `default`, `all` or `custom`, and `stayFrom` and `stayTo` are `Y-m-d`
 * or null for an open end. `everyone` is the Everyone mode of the movement tabs. `sort` is a list sort name with a
 * leading `-` for descending. See docs/12-reservations/18-list-views.md.
 */
class ReservationListFiltersData extends Data
{
    /**
     * @param  list<ReservationStatus>  $statuses
     */
    public function __construct(
        public string $tab = '',
        public array $statuses = [],
        public ?int $source = null,
        public ?string $search = null,
        public ?RemarkKind $remark = null,
        public string $stayMode = 'all',
        public ?string $stayFrom = null,
        public ?string $stayTo = null,
        public bool $everyone = false,
        public string $sort = 'arrival',
    ) {}

    /**
     * The same filters with the stay set to the range given, both dates included. A report reads its date range this way.
     */
    public function withStay(string $from, string $to): self
    {
        return new self(
            tab: $this->tab,
            statuses: $this->statuses,
            source: $this->source,
            search: $this->search,
            remark: $this->remark,
            stayMode: 'custom',
            stayFrom: $from,
            stayTo: $to,
            everyone: $this->everyone,
            sort: $this->sort,
        );
    }
}
