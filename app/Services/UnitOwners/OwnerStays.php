<?php

namespace App\Services\UnitOwners;

use App\Data\UnitOwners\OwnerStayRowData;
use App\Enums\SellUnit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;

class OwnerStays
{
    /** @return LengthAwarePaginator<int, OwnerStayRowData> */
    public function forRange(UnitOwnerScope $scope, CarbonImmutable $from, CarbonImmutable $to, ?int $roomId, int $page, bool $showAmounts): LengthAwarePaginator
    {
        return $this->stays($scope, $showAmounts)
            ->where('reservation_units.arrival_date', '<=', $to->toDateString())
            ->where('reservation_units.departure_date', '>', $from->toDateString())
            ->when($roomId !== null, fn (Builder $stays) => $stays->where('rooms.id', $roomId))
            ->havingRaw('count(*) filter (where unit_nights.date between ? and ?) > 0', [$from->toDateString(), $to->toDateString()])
            ->orderByDesc('first_night')
            ->orderByDesc('reservation_units.id')
            ->orderBy('rooms.id')
            ->paginate(25, page: $page)
            ->through(OwnerStayRowData::fromStay(...));
    }

    /** @return list<OwnerStayRowData> */
    public function upcoming(UnitOwnerScope $scope, CarbonImmutable $today, int $limit, bool $showAmounts): array
    {
        $stays = $this->stays($scope, $showAmounts)
            ->where('reservation_units.departure_date', '>', $today->toDateString())
            ->havingRaw('min(unit_nights.date) >= ?', [$today->toDateString()])
            ->orderBy('first_night')
            ->orderBy('reservation_units.id')
            ->orderBy('rooms.id')
            ->limit($limit)
            ->get();

        return array_map(OwnerStayRowData::fromStay(...), array_values($stays->all()));
    }

    private function stays(UnitOwnerScope $scope, bool $showAmounts): Builder
    {
        // shortcut: a unit returning to the same room forms one row with a gap. Split by contiguous nights when needed.
        return $scope->nights()
            ->join('rooms', 'rooms.id', '=', 'unit_nights.room_id')
            ->join('room_types', 'room_types.id', '=', 'rooms.room_type_id')
            ->leftJoin('reservations', fn (JoinClause $join) => $join
                ->on('reservations.id', '=', 'reservation_units.reservation_id')
                ->where('reservations.property_id', $scope->propertyId()))
            ->leftJoin('booking_sources', fn (JoinClause $join) => $join
                ->on('booking_sources.id', '=', 'reservations.booking_source_id')
                ->where('booking_sources.property_id', $scope->propertyId()))
            ->where('rooms.property_id', $scope->propertyId())
            ->where('room_types.property_id', $scope->propertyId())
            ->where('room_types.sell_unit', SellUnit::Room->value)
            ->groupBy('reservation_units.id', 'rooms.id', 'room_types.id', 'booking_sources.id')
            ->select([
                'rooms.number as room_number',
                'room_types.name as room_type_name',
                'reservation_units.adults',
                'reservation_units.children',
                'reservation_units.status',
                'booking_sources.name as source',
            ])
            ->selectRaw('min(unit_nights.date) as first_night, max(unit_nights.date) as last_night, count(*) as nights')
            ->selectRaw($showAmounts ? 'sum(unit_nights.amount) as amount' : 'null as amount');
    }
}
