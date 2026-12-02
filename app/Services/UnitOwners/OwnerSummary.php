<?php

namespace App\Services\UnitOwners;

use App\Data\UnitOwners\OwnerMonthSummaryData;
use App\Enums\SellUnit;
use App\Models\RoomOwnerContract;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OwnerSummary
{
    /** @return list<OwnerMonthSummaryData> */
    public function year(UnitOwnerScope $scope, int $year, bool $showAmounts = false): array
    {
        $start = CarbonImmutable::create($year, 1, 1)->startOfDay();

        return $this->months($scope, $start, 12, $showAmounts);
    }

    public function month(UnitOwnerScope $scope, CarbonImmutable $date, bool $showAmounts): OwnerMonthSummaryData
    {
        return $this->months($scope, $date->startOfMonth(), 1, $showAmounts)[0];
    }

    /** @return Collection<int, RoomOwnerContract> */
    public function roomContracts(UnitOwnerScope $scope): Collection
    {
        return $scope->contracts()->filter(
            fn (RoomOwnerContract $contract): bool => $contract->room->roomType->sell_unit === SellUnit::Room,
        );
    }

    /**
     * @param  positive-int  $count
     * @return non-empty-list<OwnerMonthSummaryData>
     */
    private function months(UnitOwnerScope $scope, CarbonImmutable $start, int $count, bool $showAmounts): array
    {
        $end = $start->addMonths($count)->subDay()->toDateString();
        $from = $start->toDateString();
        $contracts = $this->roomContracts($scope);
        $roomIds = $contracts->pluck('room_id')->unique()->all();

        $bookedNights = $scope->nights()
            ->whereIntegerInRaw('unit_nights.room_id', $roomIds)
            ->whereBetween('unit_nights.date', [$from, $end]);

        $booked = (clone $bookedNights)
            ->selectRaw("to_char(unit_nights.date, 'YYYY-MM') as month, count(*) as nights")
            ->when($showAmounts, fn (Builder $query) => $query->selectRaw('sum(unit_nights.amount) as amount'))
            ->groupBy('month')
            ->get()
            ->keyBy('month');

        $blockWindows = $scope->blocks()
            ->whereIntegerInRaw('room_blocks.room_id', $roomIds)
            ->where('room_blocks.starts_on', '<=', $end)
            ->where('room_blocks.ends_on', '>=', $from)
            ->select('room_blocks.room_id')
            ->selectRaw('greatest(room_blocks.starts_on, room_owner_contracts.starts_on, ?::date) as first_night', [$from])
            ->selectRaw('least(room_blocks.ends_on, room_owner_contracts.ends_on, ?::date) as last_night', [$end]);

        $blocked = DB::query()->fromSub($blockWindows, 'block_windows')
            ->crossJoin(DB::raw('lateral generate_series(0, last_night - first_night) as offsets(days)'))
            ->whereNotExists($bookedNights
                ->select('unit_nights.date')
                ->whereColumn('unit_nights.room_id', 'block_windows.room_id')
                ->whereRaw('unit_nights.date = first_night + offsets.days'))
            ->selectRaw("to_char(first_night + offsets.days, 'YYYY-MM') as month")
            ->selectRaw('count(distinct (block_windows.room_id, first_night + offsets.days)) as nights')
            ->groupBy('month')
            ->pluck('nights', 'month');

        return array_map(function (int $offset) use ($start, $contracts, $blocked, $booked, $showAmounts): OwnerMonthSummaryData {
            $month = $start->addMonths($offset);
            $key = $month->format('Y-m');

            return OwnerMonthSummaryData::fromCounts(
                month: $key,
                nightsOwned: $this->nightsOwned($contracts, $month),
                nightsBlocked: (int) ($blocked[$key] ?? 0),
                nightsBooked: (int) ($booked[$key]->nights ?? 0),
                amount: $showAmounts ? (string) ($booked[$key]->amount ?? '0.00') : null,
            );
        }, range(0, $count - 1));
    }

    /** @param Collection<int, RoomOwnerContract> $contracts */
    private function nightsOwned(Collection $contracts, CarbonImmutable $month): int
    {
        $monthEnd = $month->addMonth()->subDay();

        return $contracts->sum(function (RoomOwnerContract $contract) use ($month, $monthEnd): int {
            $first = max($month, $contract->starts_on);
            $last = min($monthEnd, $contract->ends_on ?? $monthEnd);

            return $first > $last ? 0 : (int) $first->diffInDays($last) + 1;
        });
    }
}
