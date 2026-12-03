<?php

namespace App\Data\Facilities;

use Spatie\LaravelData\Data;

/**
 * What the Book tour Sheet sends: the day package, the date and session times, the party, and on a reservation the
 * folio it is charged to (`chargeTo`, as the Book facility Sheet sends it). `overrideTotal` replaces the sheet price
 * and needs `overrideReason`. See docs/09-packages/05-day-packages.md#book-a-tour.
 */
class TourInputData extends Data
{
    /**
     * @param  list<int>  $childAges
     */
    public function __construct(
        public int $ratePlanId,
        public string $tourDate,
        public string $startsAt,
        public string $endsAt,
        public int $adults,
        public array $childAges = [],
        public ?string $chargeTo = null,
        public ?string $overrideTotal = null,
        public ?string $overrideReason = null,
        public ?string $notes = null,
    ) {}
}
