<?php

namespace App\Data\Rates;

use Spatie\LaravelData\Data;

/** The rate calendar for a date range: the room type groups and the plans whose prices are running out. */
class RateCalendarData extends Data
{
    /**
     * @param  list<string>  $dates  Every date of the range as `Y-m-d`.
     * @param  list<RateCalendarRoomTypeData>  $roomTypes
     * @param  list<RateCalendarEndingData>  $ending
     * @param  list<MarketDateData>  $marketDates  Holidays and events in the range that count for the property.
     */
    public function __construct(
        public string $from,
        public string $to,
        public array $dates,
        public array $roomTypes,
        public array $ending,
        public array $marketDates,
    ) {}
}
