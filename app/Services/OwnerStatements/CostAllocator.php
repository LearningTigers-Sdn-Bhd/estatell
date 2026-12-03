<?php

namespace App\Services\OwnerStatements;

use App\Enums\CostAllocation;
use App\Enums\CostScope;
use App\Enums\OwnerRevenueBase;
use App\Enums\PropertyCostCategory;
use App\Enums\SellUnit;
use App\Models\PropertyCost;
use App\Models\Room;
use App\Services\UnitOwners\UnitOwnerScope;
use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class CostAllocator
{
    /** Reads the costs of the month and who carries them: four queries, however many owners the property has. */
    public function prepare(int $propertyId, CarbonImmutable $month, OwnerRevenueBase $base): MonthContext
    {
        $costs = PropertyCost::query()->where('property_id', $propertyId)->appliesToMonth($month)->orderBy('id')->get();
        if ($costs->isEmpty()) {
            return new MonthContext($month, $base, $costs, [], []);
        }

        $rooms = Room::query()->where('property_id', $propertyId)
            ->whereHas('roomType', fn ($types) => $types->where('property_id', $propertyId)->where('sell_unit', SellUnit::Room));
        $activePool = $costs->contains('scope', CostScope::AllUnits)
            ? array_fill_keys((clone $rooms)->active()->pluck('id')->all(), true)
            : [];
        $chosenCostIds = $costs->where('scope', CostScope::ChosenUnits)->modelKeys();
        $chosenPools = $chosenCostIds === [] ? [] : DB::table('property_cost_rooms')
            ->where('property_id', $propertyId)
            ->whereIntegerInRaw('property_cost_id', $chosenCostIds)
            ->whereIn('room_id', (clone $rooms)->select('id'))
            ->get(['property_cost_id', 'room_id'])
            ->groupBy('property_cost_id')
            ->map(fn ($rows) => array_fill_keys($rows->pluck('room_id')->all(), true))
            ->all();

        $pools = [];
        foreach ($costs as $cost) {
            $pools[$cost->id] = $cost->scope === CostScope::AllUnits ? $activePool : ($chosenPools[$cost->id] ?? []);
        }

        $nightsByRoom = $costs->contains('allocation', CostAllocation::ByNights)
            ? $this->nightsByRoom($propertyId, $month)
            : [];

        return new MonthContext($month, $base, $costs, $pools, $nightsByRoom);
    }

    /**
     * @param  array<int, array{roomId: int, heldDays: int}>  $windows  Indexed by ownership ID.
     * @return array<int, list<array{name: string, category: PropertyCostCategory, cents: BigInteger}>>
     */
    public function allocate(MonthContext $context, array $windows): array
    {
        $month = $context->month;
        $nightsByRoom = $context->nightsByRoom;
        $allocated = [];

        foreach ($context->costs as $cost) {
            $pool = $context->pools[$cost->id];
            $poolNights = $cost->allocation === CostAllocation::ByNights
                ? array_sum(array_intersect_key($nightsByRoom, $pool))
                : 0;
            $totalWeight = $poolNights > 0 ? $poolNights : count($pool);
            $costCents = BigDecimal::of($cost->amount)->toScale(2, RoundingMode::Unnecessary)->getUnscaledValue();

            foreach ($windows as $ownershipId => $window) {
                $roomId = $window['roomId'];
                if (! isset($pool[$roomId])) {
                    continue;
                }

                $weight = $poolNights > 0 ? ($nightsByRoom[$roomId] ?? 0) : 1;
                $allocated[$ownershipId][] = [
                    'name' => $cost->name,
                    'category' => $cost->category,
                    'cents' => $costCents->multipliedBy($weight)->multipliedBy($window['heldDays'])
                        ->dividedBy($totalWeight * $month->daysInMonth, RoundingMode::HalfUp),
                ];
            }
        }

        return $allocated;
    }

    /** @return array<int, int> */
    private function nightsByRoom(int $propertyId, CarbonImmutable $month): array
    {
        return DB::table('unit_nights')
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_nights.reservation_unit_id')
            ->where('reservation_units.property_id', $propertyId)
            ->whereIn('reservation_units.status', UnitOwnerScope::VISIBLE_STATUSES)
            ->whereNotNull('unit_nights.room_id')
            ->whereBetween('unit_nights.date', [$month->toDateString(), $month->endOfMonth()->toDateString()])
            ->select('unit_nights.room_id')
            ->selectRaw('count(*) as nights')
            ->groupBy('unit_nights.room_id')
            ->pluck('nights', 'room_id')
            ->map(fn (mixed $nights): int => (int) $nights)
            ->all();
    }
}
