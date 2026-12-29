<?php

namespace App\Services\Reports;

use App\Data\Reports\ReportFilters;
use App\Models\Property;
use Carbon\CarbonImmutable;

/**
 * The dates of the Invoice summary as stored bounds: `start` is the first day at midnight in the property time zone,
 * `end` the day after the last day, both in the app time zone, so `start <= issued_at < end`. `date()` turns a stored
 * time back into the property's `Y-m-d`.
 */
final readonly class InvoicePeriod
{
    public function __construct(
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public string $timeZone,
    ) {}

    public static function for(Property $property, ReportFilters $filters): self
    {
        $appTimeZone = (string) config('app.timezone');
        $timeZone = $property->loadMissing('settings')->settings->time_zone ?? $appTimeZone;

        return new self(
            start: CarbonImmutable::parse($filters->from, $timeZone)->startOfDay()->setTimezone($appTimeZone),
            end: CarbonImmutable::parse($filters->to, $timeZone)->addDay()->startOfDay()->setTimezone($appTimeZone),
            timeZone: $timeZone,
        );
    }

    public function date(CarbonImmutable $at): string
    {
        return $at->setTimezone($this->timeZone)->toDateString();
    }
}
