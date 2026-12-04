<?php

namespace App\Services\UnitOwners;

use App\Data\UnitOwners\OwnerDashboardStatsData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class OwnerDashboardStats
{
    public function __construct(private OwnerSummary $summary) {}

    /** @return list<array{date: string, booked: int}> */
    public function nightlyBookings(UnitOwnerScope $scope, CarbonImmutable $today): array
    {
        $start = $today->startOfMonth();
        $counts = $scope->nights()
            ->whereBetween('unit_nights.date', [$start->toDateString(), $today->endOfMonth()->toDateString()])
            ->select('unit_nights.date')
            ->selectRaw('count(distinct unit_nights.room_id) as booked')
            ->groupBy('unit_nights.date')
            ->pluck('booked', 'date');

        $nights = [];
        for ($day = 1; $day <= $start->daysInMonth; $day++) {
            $date = $start->day($day)->toDateString();
            $nights[] = ['date' => $date, 'booked' => (int) ($counts[$date] ?? 0)];
        }

        return $nights;
    }

    public function for(UnitOwnerScope $scope, CarbonImmutable $today, bool $showAmounts): OwnerDashboardStatsData
    {
        $month = $this->summary->month($scope, $today, $showAmounts);
        $roomIds = $this->summary->roomContracts($scope)->pluck('room_id')->unique()->all();

        $arrivals = $scope->nights()
            ->whereIntegerInRaw('unit_nights.room_id', $roomIds)
            ->where('reservation_units.arrival_date', '<=', $today->addDays(6)->toDateString())
            ->where('reservation_units.departure_date', '>', $today->toDateString())
            ->where('unit_nights.date', '<=', $today->addDays(6)->toDateString())
            ->select('unit_nights.reservation_unit_id', 'unit_nights.room_id')
            ->groupBy('unit_nights.reservation_unit_id', 'unit_nights.room_id')
            ->havingRaw('min(unit_nights.date) >= ?', [$today->toDateString()]);

        return OwnerDashboardStatsData::fromMonth($month, DB::query()->fromSub($arrivals, 'arrivals')->count());
    }
}
