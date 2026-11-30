<?php

namespace App\Services\Transportation;

use App\Actions\Transportation\TransportLegResult;
use App\Enums\StayType;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Models\ReservationUnit;

/**
 * Whether a unit's leg in one mode and direction can still change, and why not. In while the unit is Confirmed; Out
 * while it is Confirmed or CheckedIn. A mode that sets the unit's time (boat) has no legs on a day use unit, because its
 * times are its start and end. The Actions refuse with it and the Transport tab shows ✎ from it. Reads only.
 * Replaced `TransportLegAccess` and `TransportLegAccess` in step 11.
 */
class TransportLegAccess
{
    public function refusalFor(ReservationUnit $unit, TransportMode $mode, TransportDirection $direction): ?string
    {
        if ($unit->stay_type === StayType::DayUse && $mode->strategy()->setsUnitTime()) {
            return TransportLegResult::REFUSAL_DAY_USE;
        }

        if (! in_array($unit->status, $direction->unitStatuses(), true)) {
            return TransportLegResult::REFUSAL_UNIT_NOT_OPEN;
        }

        return null;
    }
}
