<?php

namespace App\Services\Reports;

use App\Enums\RoomBlockReason;
use App\Enums\SellUnit;
use App\Models\Property;
use App\Models\RoomBlock;
use App\Services\Property\PropertyToday;
use Carbon\CarbonImmutable;

/**
 * The rooms and beds that a room block keeps off sale on each date: **house use** (the Owner use reason) and **out of
 * order** (every other reason). They count units as `AvailabilityService` does: a whole-room block on a dorm is every
 * active bed of it, and a unit blocked twice on one night counts once.
 *
 * For dates still ahead only open blocks count, so available + house use + out of order is every active unit. For
 * closed dates a block that ended early counts up to the night before the day it ended. See
 * docs/22-reports/04-history-and-forecast.md.
 */
class BlockedUnitCounts
{
    public function __construct(private PropertyToday $today) {}

    /**
     * @param  bool  $closed  Whether the dates are closed, so blocks that have ended since count too.
     * @return array<string, array{house_use: int, out_of_order: int}> Keyed by `Y-m-d`; a date with no block is not in the list.
     */
    public function between(Property $property, CarbonImmutable $from, CarbonImmutable $to, bool $closed): array
    {
        $counts = [];

        foreach ($this->blockedUnits($property, $from, $to, $closed) as [$date, $block]) {
            $counts[$date] ??= ['house_use' => 0, 'out_of_order' => 0];
            $counts[$date][$block->reason === RoomBlockReason::OwnerUse ? 'house_use' : 'out_of_order']++;
        }

        return $counts;
    }

    /**
     * Every blocked unit, whatever the reason, by room type.
     *
     * @param  bool  $closed  Whether the dates are closed, so blocks that have ended since count too.
     * @return array<string, array<int, int>> By `Y-m-d`, then room type id; only those with a block.
     */
    public function byRoomType(Property $property, CarbonImmutable $from, CarbonImmutable $to, bool $closed): array
    {
        $counts = [];

        foreach ($this->blockedUnits($property, $from, $to, $closed) as [$date, $block]) {
            $counts[$date][$block->room->room_type_id] = ($counts[$date][$block->room->room_type_id] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * One entry for each blocked unit and night, with the first block that takes it.
     *
     * @return list<array{string, RoomBlock}>
     */
    private function blockedUnits(Property $property, CarbonImmutable $from, CarbonImmutable $to, bool $closed): array
    {
        $blocks = RoomBlock::query()
            ->where('property_id', $property->id)
            ->when(! $closed, fn ($blocks) => $blocks->open())
            ->overlapping($from->toDateString(), $to->toDateString())
            ->whereHas('room', fn ($rooms) => $rooms->active())
            ->with(['room.roomType', 'room.beds' => fn ($beds) => $beds->active()])
            ->orderBy('id')
            ->get();
        $timeZone = $this->today->now($property)->getTimezone();
        $counted = [];
        $blocked = [];

        foreach ($blocks as $block) {
            $units = $this->units($block);
            $first = max($block->starts_on->toDateString(), $from->toDateString());
            $last = min($block->ends_on->toDateString(), $to->toDateString());

            if ($block->completed_at !== null) {
                $last = min($last, $block->completed_at->setTimezone($timeZone)->subDay()->toDateString());
            }

            for ($day = CarbonImmutable::parse($first); $day->toDateString() <= $last; $day = $day->addDay()) {
                $date = $day->toDateString();

                foreach ($units as $unit) {
                    if (isset($counted[$date][$unit])) {
                        continue;
                    }

                    $counted[$date][$unit] = true;
                    $blocked[] = [$date, $block];
                }
            }
        }

        return $blocked;
    }

    /**
     * The sellable units the block takes: the room, or its active beds when the room type sells beds.
     *
     * @return list<string>
     */
    private function units(RoomBlock $block): array
    {
        if ($block->room->roomType->sell_unit === SellUnit::Room) {
            return $block->bed_id === null ? ['room:'.$block->room_id] : [];
        }

        $beds = $block->bed_id === null ? $block->room->beds : $block->room->beds->where('id', $block->bed_id);

        return array_values($beds->map(fn ($bed): string => 'bed:'.$bed->id)->all());
    }
}
