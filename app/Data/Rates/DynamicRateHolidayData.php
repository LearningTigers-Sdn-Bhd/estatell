<?php

namespace App\Data\Rates;

use Spatie\LaravelData\Data;

/** The change on the dates of a calendar, or on one of them. `percent` is signed: a negative value lowers the price. */
class DynamicRateHolidayData extends Data
{
    public function __construct(
        public int $calendarId,
        /** Null for every date of the calendar. */
        public ?int $dateId,
        public string $percent,
    ) {}
}
