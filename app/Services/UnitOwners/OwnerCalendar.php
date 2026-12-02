<?php

namespace App\Services\UnitOwners;

use App\Data\UnitOwners\OwnerCalendarCellData;
use App\Data\UnitOwners\OwnerCalendarRowData;
use App\Enums\OwnerNightState;
use App\Enums\RoomBlockReason;
use App\Enums\SellUnit;
use App\Models\RoomOwnerContract;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriodImmutable;

class OwnerCalendar
{
    /** @return list<OwnerCalendarRowData> */
    public function month(UnitOwnerScope $scope, CarbonImmutable $month): array
    {
        $first = $month->startOfMonth()->toDateString();
        $last = $month->endOfMonth()->toDateString();
        $contracts = $scope->contracts()
            ->filter(fn (RoomOwnerContract $contract): bool => $contract->room->property_id === $scope->propertyId()
                && $contract->room->roomType->property_id === $scope->propertyId()
                && $contract->room->roomType->sell_unit === SellUnit::Room
                && $contract->starts_on->toDateString() <= $last
                && ($contract->ends_on === null || $contract->ends_on->toDateString() >= $first))
            ->groupBy('room_id')
            ->sortBy(fn ($windows): string => $windows->firstOrFail()->room->number, SORT_NATURAL);

        $booked = $scope->nights()
            ->whereBetween('unit_nights.date', [$first, $last])
            ->get(['unit_nights.room_id', 'unit_nights.date'])
            ->groupBy('room_id')
            ->map(fn ($nights) => $nights->keyBy('date'));

        $blocks = [];
        foreach ($scope->blocks()
            ->where('room_blocks.starts_on', '<=', $last)
            ->where('room_blocks.ends_on', '>=', $first)
            ->distinct()
            ->get(['room_blocks.room_id', 'room_blocks.starts_on', 'room_blocks.ends_on', 'room_blocks.reason']) as $block) {
            $state = $block->reason === RoomBlockReason::OwnerUse->value ? OwnerNightState::OwnerStay : OwnerNightState::Blocked;
            $start = max($first, (string) $block->starts_on);
            $end = min($last, (string) $block->ends_on);

            foreach (CarbonPeriodImmutable::create($start, $end) as $day) {
                $date = $day->toDateString();
                if ($state === OwnerNightState::OwnerStay || ! isset($blocks[$block->room_id][$date])) {
                    $blocks[$block->room_id][$date] = $state;
                }
            }
        }

        $days = iterator_to_array(CarbonPeriodImmutable::create($first, $last), false);
        $rows = [];

        foreach ($contracts as $roomId => $windows) {
            $cells = [];
            foreach ($days as $day) {
                $date = $day->toDateString();
                $owned = $windows->contains(fn (RoomOwnerContract $contract): bool => $contract->starts_on->lte($day)
                    && ($contract->ends_on === null || $contract->ends_on->gte($day)));

                $cells[] = OwnerCalendarCellData::forDate($day, match (true) {
                    ! $owned => OwnerNightState::NotOwned,
                    isset($booked[$roomId][$date]) => OwnerNightState::Booked,
                    default => $blocks[$roomId][$date] ?? OwnerNightState::Free,
                });
            }

            $rows[] = OwnerCalendarRowData::forRoom($windows->firstOrFail()->room, $cells);
        }

        return $rows;
    }
}
