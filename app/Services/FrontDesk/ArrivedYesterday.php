<?php

namespace App\Services\FrontDesk;

use App\Enums\StayType;
use App\Enums\UnitStatus;
use App\Models\ReservationUnit;
use Carbon\CarbonInterface;

/**
 * The rule for a guest who came the day before the booked arrival and was not checked in before the night audit: the
 * unit is Confirmed, it is not a day use, it arrives on the business date and the new arrival is the day before.
 * `ChangeUnitDates` then accepts that one past arrival, and the Change dates form goes on to Check in. It reads only.
 * See docs/18-front-desk/01-check-in-and-check-out.md#guest-came-yesterday.
 */
class ArrivedYesterday
{
    public function applies(ReservationUnit $unit, CarbonInterface $newArrival, CarbonInterface $businessDate): bool
    {
        return $unit->status === UnitStatus::Confirmed
            && $unit->stay_type !== StayType::DayUse
            && $unit->arrival_date->toDateString() === $businessDate->toDateString()
            && $newArrival->toDateString() === $businessDate->toImmutable()->subDay()->toDateString();
    }
}
