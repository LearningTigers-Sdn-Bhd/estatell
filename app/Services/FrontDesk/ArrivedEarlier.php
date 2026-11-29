<?php

namespace App\Services\FrontDesk;

use App\Enums\StayType;
use App\Enums\UnitStatus;
use App\Models\ReservationUnit;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The rule for a guest who came before the booked arrival and was not checked in before the night audit: the unit is
 * Confirmed (so not checked in yet), it is not a day use, it arrives on the business date or up to two days before it
 * (a missed arrival, or one already moved back once), and the new arrival is earlier, at most two days before the
 * business date.
 * `ChangeUnitDates` then accepts that past arrival when the new departure is the business date or later, and the
 * Change dates form goes on to Check in. A stay that ended before the business date is a Past stay. It reads only.
 * See docs/18-front-desk/01-check-in-and-check-out.md#guest-came-before-the-booked-arrival.
 */
class ArrivedEarlier
{
    public const MAX_DAYS_BACK = 2;

    /**
     * The new arrival is in the allowed window, whatever the departure.
     */
    public function applies(ReservationUnit $unit, CarbonInterface $newArrival, CarbonInterface $businessDate): bool
    {
        $business = CarbonImmutable::instance($businessDate)->startOfDay();
        $arrival = CarbonImmutable::instance($newArrival)->startOfDay();

        return $unit->status === UnitStatus::Confirmed
            && $unit->stay_type !== StayType::DayUse
            && $unit->arrival_date->toDateString() <= $business->toDateString()
            && $unit->arrival_date->toDateString() >= $business->subDays(self::MAX_DAYS_BACK)->toDateString()
            && $arrival->lt($unit->arrival_date->toImmutable()->startOfDay())
            && $arrival->gte($business->subDays(self::MAX_DAYS_BACK));
    }

    /**
     * The new stay ended before the business date: check-in cannot reach it, so it is refused.
     */
    public function endedBeforeToday(CarbonInterface $newDeparture, CarbonInterface $businessDate): bool
    {
        return CarbonImmutable::instance($newDeparture)->startOfDay()->lt(CarbonImmutable::instance($businessDate)->startOfDay());
    }
}
