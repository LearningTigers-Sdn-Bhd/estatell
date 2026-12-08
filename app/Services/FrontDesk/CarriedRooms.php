<?php

namespace App\Services\FrontDesk;

use App\Enums\SellUnit;
use App\Models\ReservationUnit;
use App\Models\RoomType;
use App\Models\UnitNight;
use App\Services\Availability\FreeUnits;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The room or bed that the added nights of a date change take over: that of the nearest night that stays, or of the
 * nearest old night when none stays (unless it is no longer sold). `ChangeUnitDates` assigns it and the group preview
 * warns about it, so both agree. It reads only. See docs/18-front-desk/01-check-in-and-check-out.md.
 */
class CarriedRooms
{
    public function __construct(private FreeUnits $freeUnits) {}

    /**
     * One entry per run of added nights: its dates, the room or bed id of the neighbouring night (null when it has
     * none) and whether that room or bed is free on the whole run. The unit's own nights never count as taken.
     *
     * @param  Collection<int, UnitNight>  $previous  The unit's nights before the change, in date order.
     * @param  list<non-empty-list<CarbonImmutable>>  $runs  The added nights, as runs of consecutive dates.
     * @return list<array{dates: non-empty-list<CarbonImmutable>, carried: int|null, free: bool}>
     */
    public function forRuns(ReservationUnit $unit, RoomType $roomType, Collection $previous, array $runs, CarbonImmutable $arrival, CarbonImmutable $departure): array
    {
        $kept = $previous->filter(fn (UnitNight $night): bool => $night->date->gte($arrival) && $night->date->lt($departure));
        $entries = [];

        foreach ($runs as $run) {
            $neighbour = $this->neighbour($kept->isEmpty() ? $previous : $kept, $run[0]);
            $carried = $roomType->sell_unit === SellUnit::Room ? $neighbour?->room_id : $neighbour?->bed_id;
            $free = $carried !== null
                && ($kept->isNotEmpty() || $this->freeUnits->isSellable($roomType, $carried))
                && $this->freeUnits->firstTakenNight($roomType, $carried, $run[0], $run[array_key_last($run)]->addDay(), $unit->id, $unit->arrival_time, $unit->departure_time) === null;
            $entries[] = ['dates' => $run, 'carried' => $carried, 'free' => $free];
        }

        return $entries;
    }

    /**
     * The night next to a run: the last one before it, or the first one after it.
     *
     * @param  Collection<int, UnitNight>  $nights
     */
    private function neighbour(Collection $nights, CarbonImmutable $runStart): ?UnitNight
    {
        return $nights->last(fn (UnitNight $night): bool => $night->date->lt($runStart))
            ?? $nights->first(fn (UnitNight $night): bool => $night->date->gt($runStart));
    }
}
