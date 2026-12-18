<?php

namespace App\Data\Channels\Dashboard;

use Spatie\LaravelData\Data;

/**
 * The admin Channel Manager overview.
 */
class AdminOverviewData extends Data
{
    /**
     * @param  list<AdminPropertyRowData>  $rows
     * @param  list<AdminEventData>  $latest
     * @param  list<AdminSourceData>  $sources  New bookings by OTA since `$sourcesFrom`, most first.
     */
    public function __construct(
        public int $properties,
        public int $live,
        public int $needAction,
        public int $bookingsToday,
        public array $rows,
        public array $latest,
        public array $sources,
        public string $sourcesFrom,
    ) {}
}
