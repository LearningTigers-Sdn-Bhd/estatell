<?php

namespace App\Services\Boats;

use App\Enums\RunKind;
use App\Enums\TransportDirection;
use App\Models\TransportDeparture;
use App\Models\TransportRun;
use Carbon\CarbonInterface;

/**
 * The property-side time a trip takes on a date: the main sailing's own time when the date has one, else the timetable.
 * `SetTransportLeg` and `SyncBoatTripsToStay` read it, so a trip booked or moved onto a date with a changed time gets that time.
 * Reads only. See docs/24-transportation/04-sailings.md#times.
 */
class SailingTimes
{
    /** `HH:MM:SS`: the arrival for Boat in, the departure for Boat out. */
    public function forTrip(TransportDeparture $departure, CarbonInterface $date): string
    {
        $column = $departure->direction === TransportDirection::In ? 'arrives_at' : 'leaves_at';
        $own = TransportRun::query()
            ->where('transport_departure_id', $departure->id)
            ->whereDate('date', $date->toDateString())
            ->where('kind', RunKind::Guests->value)
            ->orderBy('id')
            ->value($column);

        return substr((string) ($own ?? $departure->direction->propertyTime($departure)), 0, 5).':00';
    }
}
