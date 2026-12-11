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
     */
    public function __construct(
        public int $properties,
        public int $live,
        public int $needAction,
        public int $bookingsToday,
        public array $rows,
        public array $latest,
    ) {}
}
