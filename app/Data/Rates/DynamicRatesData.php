<?php

namespace App\Data\Rates;

use App\Models\DynamicRateHoliday;
use App\Models\DynamicRateSetting;
use App\Models\DynamicRateTier;
use App\Models\MarketCalendar;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Data;

/** The dynamic rates of a property, as the settings page edits them. */
class DynamicRatesData extends Data
{
    /**
     * @param  list<DynamicRateTierData>  $tiers  By occupancy, lowest first
     * @param  list<DynamicRateHolidayData>  $holidays
     * @param  list<int>  $ratePlanIds
     * @param  list<int>  $roomTypeIds
     */
    public function __construct(
        public bool $enabled,
        public array $tiers,
        public array $holidays,
        public array $ratePlanIds,
        public array $roomTypeIds,
    ) {}

    /**
     * Picks that can no longer be chosen, such as an archived plan or a holiday that is over, are left out. A property that never saved starts
     * off, with everything picked.
     *
     * @param  list<int>  $planIds  The plans that can be picked
     * @param  list<int>  $roomTypeIds  The room types that can be picked
     * @param  Collection<int, MarketCalendar>  $calendars  The calendars that can be picked, with their `dates`
     */
    public static function fromModel(?DynamicRateSetting $settings, array $planIds, array $roomTypeIds, Collection $calendars): self
    {
        if ($settings === null) {
            return new self(false, [], [], $planIds, $roomTypeIds);
        }

        return new self(
            enabled: $settings->enabled,
            tiers: array_values($settings->tiers->map(fn (DynamicRateTier $tier): DynamicRateTierData => DynamicRateTierData::fromModel($tier))->all()),
            holidays: self::holidays($settings, $calendars),
            ratePlanIds: array_values(array_intersect($planIds, $settings->ratePlans->modelKeys())),
            roomTypeIds: array_values(array_intersect($roomTypeIds, $settings->roomTypes->modelKeys())),
        );
    }

    /**
     * @param  Collection<int, MarketCalendar>  $calendars
     * @return list<DynamicRateHolidayData>
     */
    private static function holidays(DynamicRateSetting $settings, Collection $calendars): array
    {
        $calendarIds = $calendars->pluck('id');
        $dateIds = $calendars->flatMap(fn (MarketCalendar $calendar): Collection => $calendar->dates->pluck('id'));

        return array_values($settings->holidays
            ->filter(fn (DynamicRateHoliday $holiday): bool => $holiday->market_date_id === null
                ? $calendarIds->contains($holiday->market_calendar_id)
                : $dateIds->contains($holiday->market_date_id))
            ->map(fn (DynamicRateHoliday $holiday): DynamicRateHolidayData => new DynamicRateHolidayData(
                calendarId: (int) ($holiday->market_calendar_id ?? $holiday->marketDate?->market_calendar_id),
                dateId: $holiday->market_date_id,
                percent: $holiday->percent,
            ))
            ->all());
    }
}
