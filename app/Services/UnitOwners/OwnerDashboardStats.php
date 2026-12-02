<?php

namespace App\Services\UnitOwners;

use App\Data\UnitOwners\OwnerDashboardStatsData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class OwnerDashboardStats
{
    public function __construct(private OwnerSummary $summary) {}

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
