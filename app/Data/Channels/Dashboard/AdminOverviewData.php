<?php

namespace App\Data\Channels\Dashboard;

use App\Enums\ChannelDashboardPeriod;
use Spatie\LaravelData\Data;

/**
 * The admin Channel Manager overview.
 */
class AdminOverviewData extends Data
{
    /**
     * @param  list<AdminPropertyRowData>  $rows
     * @param  list<AdminEventData>  $latest
     * @param  list<AdminSourceData>  $sources  New bookings by OTA from `$sourcesFrom` to `$sourcesTo`, most first. With `$compare`, each has the same dates a year earlier too.
     */
    public function __construct(
        public int $properties,
        public int $live,
        public int $needAction,
        public int $bookingsToday,
        public array $rows,
        public array $latest,
        public array $sources,
        public ChannelDashboardPeriod $period,
        public string $sourcesFrom,
        public string $sourcesTo,
        public bool $compare,
    ) {}
}
