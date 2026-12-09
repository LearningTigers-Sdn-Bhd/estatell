<?php

namespace App\Services\Reports;

use App\Enums\UnitStatus;
use App\Models\Property;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The rooms and beds sold and the guests who slept in them, by date and room type, from the nights of the units that
 * stayed (CheckedIn and CheckedOut). The room type is the one of the room slept in on the night, because a room move can
 * change the room type of the booking; a night with no room counts for the booked type and sells no room. A room or a
 * bed is sold once, however many units share it, as `StatisticsCalculator` counts.
 * See docs/22-reports/01-core-reports.md#occupancy-by-room-type.
 */
class RoomTypeNightCounts
{
    /**
     * @return array<string, array<int, array{sold: int, pax: int}>> By `Y-m-d`, then room type id; only those with a night.
     */
    public function between(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $roomTypeId = 'COALESCE(rooms.room_type_id, reservation_units.room_type_id)';
        $counts = [];

        $rows = DB::table('unit_nights')
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_nights.reservation_unit_id')
            ->leftJoin('beds', 'beds.id', '=', 'unit_nights.bed_id')
            ->leftJoin('rooms', fn ($join) => $join->whereRaw('rooms.id = COALESCE(unit_nights.room_id, beds.room_id)'))
            ->where('reservation_units.property_id', $property->id)
            ->whereIn('reservation_units.status', [UnitStatus::CheckedIn->value, UnitStatus::CheckedOut->value])
            ->whereBetween('unit_nights.date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('unit_nights.date', DB::raw($roomTypeId))
            ->selectRaw("unit_nights.date as date, {$roomTypeId} as room_type_id")
            ->selectRaw('COUNT(DISTINCT unit_nights.room_id) + COUNT(DISTINCT unit_nights.bed_id) as sold')
            ->selectRaw('SUM(reservation_units.adults + reservation_units.children) as pax')
            ->get();

        foreach ($rows as $row) {
            $counts[CarbonImmutable::parse((string) $row->date)->toDateString()][(int) $row->room_type_id] = ['sold' => (int) $row->sold, 'pax' => (int) $row->pax];
        }

        return $counts;
    }
}
