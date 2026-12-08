<?php

namespace App\Data\Reservations;

use Spatie\LaravelData\Data;

/**
 * One heading of the grouped reservations list, with the reservations of the page under it. `count` is the whole group,
 * on every page. `isContinued` is true when the group started on an earlier page.
 */
class ReservationGroupData extends Data
{
    /**
     * @param  list<int>  $reservationIds
     */
    public function __construct(
        public string $key,
        public string $label,
        public int $count,
        public bool $isContinued,
        public array $reservationIds,
    ) {}
}
