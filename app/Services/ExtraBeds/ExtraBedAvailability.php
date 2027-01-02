<?php

namespace App\Services\ExtraBeds;

use App\Enums\UnitStatus;
use App\Models\ExtraBed;
use App\Models\UnitExtraBed;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * How many extra beds of each type are assigned or free on a night, calculated from the assignments. A bed counts on
 * its own nights while its unit holds inventory (Confirmed, CheckedIn, CheckedOut), so a cancelled or no-show unit
 * frees it. It reads only and stores nothing. See docs/39-extra-beds/01-overview.md#availability.
 */
class ExtraBedAvailability
{
    /**
     * The number assigned on each night from `$from` up to, not including, `$to`, by extra bed id and date. Every type
     * and night has a key.
     *
     * @param  list<int>  $extraBedIds
     * @return array<int, array<string, int>>
     */
    public function assigned(array $extraBedIds, CarbonInterface $from, CarbonInterface $to, ?int $exceptId = null): array
    {
        $nights = [];

        for ($night = CarbonImmutable::instance($from)->startOfDay(); $night->lt($to); $night = $night->addDay()) {
            $nights[$night->toDateString()] = 0;
        }

        $result = array_fill_keys($extraBedIds, $nights);

        $beds = $this->holding($extraBedIds)
            ->whereDate('starts_on', '<', CarbonImmutable::instance($to)->toDateString())
            ->whereDate('ends_on', '>', CarbonImmutable::instance($from)->toDateString())
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->get(['id', 'extra_bed_id', 'starts_on', 'ends_on']);

        foreach ($beds as $bed) {
            foreach (array_keys($nights) as $date) {
                if ($date >= $bed->starts_on->toDateString() && $date < $bed->ends_on->toDateString()) {
                    $result[$bed->extra_bed_id][$date]++;
                }
            }
        }

        return $result;
    }

    /**
     * The first night with no free bed of the type, or null when one is free on every night.
     */
    public function firstFullNight(ExtraBed $extraBed, CarbonInterface $from, CarbonInterface $to, ?int $exceptId = null): ?string
    {
        $assigned = $this->assigned([$extraBed->id], $from, $to, $exceptId)[$extraBed->id];

        return array_find_key($assigned, fn (int $count): bool => $count >= $extraBed->quantity);
    }

    /**
     * The first night from `$from` on with more than `$quantity` beds assigned, for a lower count. Null when none is.
     *
     * @return array{date: string, assigned: int}|null
     */
    public function firstNightOver(ExtraBed $extraBed, int $quantity, CarbonInterface $from): ?array
    {
        $last = $this->holding([$extraBed->id])->max('ends_on');

        if ($last === null) {
            return null;
        }

        foreach ($this->assigned([$extraBed->id], $from, CarbonImmutable::parse($last))[$extraBed->id] as $date => $count) {
            if ($count > $quantity) {
                return ['date' => $date, 'assigned' => $count];
            }
        }

        return null;
    }

    /**
     * @param  list<int>  $extraBedIds
     * @return Builder<UnitExtraBed>
     */
    private function holding(array $extraBedIds): Builder
    {
        return UnitExtraBed::query()
            ->whereIn('extra_bed_id', $extraBedIds)
            ->whereHas('reservationUnit', fn (Builder $units) => $units->whereIn('status', UnitStatus::holdingInventory()));
    }
}
