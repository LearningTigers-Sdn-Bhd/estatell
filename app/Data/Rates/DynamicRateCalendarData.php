<?php

namespace App\Data\Rates;

use App\Models\MarketCalendar;
use App\Models\MarketDate;
use Spatie\LaravelData\Data;

/** A calendar that dynamic rates can count for, with its dates that are not over. Needs the `dates` relation loaded. */
class DynamicRateCalendarData extends Data
{
    /**
     * @param  list<DynamicRateDateData>  $dates  First day first
     */
    public function __construct(
        public int $id,
        public string $name,
        public array $dates,
    ) {}

    public static function fromModel(MarketCalendar $calendar): self
    {
        return new self(
            id: $calendar->id,
            name: $calendar->name,
            dates: array_values($calendar->dates->map(fn (MarketDate $date): DynamicRateDateData => DynamicRateDateData::fromModel($date))->all()),
        );
    }
}
