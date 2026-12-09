<?php

namespace App\Services\Reports;

use App\Data\Reports\OccupancyRoomTypeRow;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportSection;
use App\Data\Reports\ReportTotals;
use App\Enums\ReportGroup;
use App\Enums\SellUnit;
use App\Models\DailyRoomTypeStatistic;
use App\Models\DailyStatistic;
use App\Models\Property;
use App\Models\RoomType;
use App\Services\Availability\AvailabilityService;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\NightAudit\StatisticsCalculator;
use Carbon\CarbonImmutable;

/**
 * One row for each room type, added up over the same dates as Occupancy › Daily: the closed dates with a night audit
 * snapshot, and the open date, worked out now. With `?group` Day or Month, one row for each period and room type.
 *
 * - A closed date reads `daily_room_type_statistics`.
 * - A closed date from before that table is an estimate: the rooms the type has today, less the blocks of the date, and
 *   the rooms slept in. `note()` says so.
 * - Guest nights come from the booked nights on every date, as on Daily.
 *
 * See docs/22-reports/01-core-reports.md#occupancy-by-room-type.
 */
class OccupancyByRoomTypeReport implements HasNote, HasSections, HasTotals, Report
{
    public function __construct(
        private CurrentBusinessDate $businessDate,
        private StatisticsCalculator $calculator,
        private AvailabilityService $availability,
        private BlockedUnitCounts $blockedUnits,
        private RoomTypeNightCounts $nightCounts,
    ) {}

    /**
     * One row for each room type over the range, or with `?group` Day or Month, for each period and room type. Private
     * rooms come before shared dorms in each period. A room type with no nights in a period is left out.
     *
     * @param  list<int|string>|null  $rowKeys
     * @return list<OccupancyRoomTypeRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        $from = CarbonImmutable::parse($filters->from);
        $to = CarbonImmutable::parse($filters->to);
        $open = $this->businessDate->date($property);
        $group = $this->group($filters);
        $roomTypes = RoomType::query()->where('property_id', $property->id)->ordered()->get();
        $nights = $this->nightCounts->between($property, $from, $to);
        $figures = $this->closedFigures($property, $filters, $open, $roomTypes, $nights);

        if ($open !== null && $open->betweenIncluded($from, $to)) {
            $figures[$open->toDateString()] = $this->calculator->roomTypesForDate($property, $open);
        }

        ksort($figures);
        $periods = [];

        foreach ($figures as $date => $byType) {
            $period = match ($group) {
                ReportGroup::Day => $date,
                ReportGroup::Month => substr($date, 0, 7),
                default => null,
            };
            $periods[$period ?? ''][] = $date;
        }

        $selected = $rowKeys === null ? null : array_map('strval', $rowKeys);
        $rows = [];

        foreach ($periods as $period => $dates) {
            $periodRows = [];

            foreach ($roomTypes as $roomType) {
                $available = 0;
                $sold = 0;
                $pax = 0;

                foreach ($dates as $date) {
                    $available += $figures[$date][$roomType->id]['available'] ?? 0;
                    $sold += $figures[$date][$roomType->id]['sold'] ?? 0;
                    $pax += $nights[$date][$roomType->id]['pax'] ?? 0;
                }

                $key = $period === '' ? $roomType->id : "{$period}:{$roomType->id}";

                if ($available + $sold + $pax > 0 && ($selected === null || in_array((string) $key, $selected, true))) {
                    $periodRows[] = new OccupancyRoomTypeRow(
                        $key,
                        $roomType->name,
                        $available,
                        $sold,
                        $pax,
                        ReportFigures::percentOrNull($sold, $available),
                        $roomType->sell_unit,
                        $period === '' ? null : (string) $period,
                        $group === ReportGroup::Day && $open !== null && $period === $open->toDateString(),
                    );
                }
            }

            array_push($rows, ...$this->ofSellUnit($periodRows, SellUnit::Room), ...$this->ofSellUnit($periodRows, SellUnit::Bed));
        }

        return $rows;
    }

    /**
     * Sums of the nights, with the occupancy worked out from them. It is the grand total when the rows fall in more than
     * one section.
     *
     * @param  list<OccupancyRoomTypeRow>  $rows
     */
    public function totals(array $rows): ReportTotals
    {
        $periods = array_unique(array_map(fn (OccupancyRoomTypeRow $row): string => (string) $row->period, $rows));
        $hasBoth = $this->ofSellUnit($rows, SellUnit::Room) !== [] && $this->ofSellUnit($rows, SellUnit::Bed) !== [];

        return $this->sum($rows, $hasBoth || count($periods) > 1 ? __('Grand total') : null);
    }

    /**
     * Private rooms, then Shared dorms, for the whole range or for each day or month, titled with the period. Each
     * section has its total when there is more than one section. The open date is marked live.
     *
     * @param  list<OccupancyRoomTypeRow>  $rows
     * @return list<ReportSection>
     */
    public function sections(array $rows, ReportFilters $filters): array
    {
        $group = $this->group($filters);
        $byPeriod = [];

        foreach ($rows as $row) {
            $byPeriod[(string) $row->period][] = $row;
        }

        $sections = [];

        foreach ($byPeriod as $period => $periodRows) {
            $blocks = array_filter([
                __('Private rooms') => $this->ofSellUnit($periodRows, SellUnit::Room),
                __('Shared dorms') => $this->ofSellUnit($periodRows, SellUnit::Bed),
            ]);
            $label = $period === '' ? null : $this->periodLabel((string) $period, $group, $periodRows[0]->live);

            foreach ($blocks as $title => $blockRows) {
                $sections[] = new ReportSection(
                    title: match (true) {
                        $label === null => $title,
                        count($blocks) > 1 => __(':period · :section', ['period' => $label, 'section' => $title]),
                        default => $label,
                    },
                    rowKeys: array_map(fn (OccupancyRoomTypeRow $row): int|string => $row->key, $blockRows),
                    totals: $this->sum($blockRows),
                );
            }
        }

        if (count($sections) === 1) {
            $sections[0]->totals = null;
        }

        return $sections;
    }

    /**
     * Says up to which date the rooms available are an estimate, when the range has such a date.
     */
    public function note(Property $property, ReportFilters $filters): ?string
    {
        $estimated = $this->estimatedDates($property, $filters, $this->businessDate->date($property));

        return $estimated === [] ? null : __('Figures up to :date are an estimate, based on the rooms you have today. They were not saved by room type then.', [
            'date' => CarbonImmutable::parse(max($estimated))->format('j M Y'),
        ]);
    }

    /**
     * @param  iterable<RoomType>  $roomTypes
     * @param  array<string, array<int, array{sold: int, pax: int}>>  $nights
     * @return array<string, array<int, array{available: int, sold: int}>> By date, then room type id.
     */
    private function closedFigures(Property $property, ReportFilters $filters, ?CarbonImmutable $open, iterable $roomTypes, array $nights): array
    {
        $figures = [];
        $saved = DailyRoomTypeStatistic::query()
            ->where('property_id', $property->id)
            ->whereBetween('business_date', [$filters->from, $this->lastClosed($filters, $open)])
            ->get();

        foreach ($saved as $statistic) {
            $figures[$statistic->business_date->toDateString()][$statistic->room_type_id] = ['available' => $statistic->available, 'sold' => $statistic->sold];
        }

        $estimated = $this->estimatedDates($property, $filters, $open);

        if ($estimated === []) {
            return $figures;
        }

        $first = CarbonImmutable::parse(min($estimated));
        $last = CarbonImmutable::parse(max($estimated));
        $blocked = $this->blockedUnits->byRoomType($property, $first, $last, closed: true);

        foreach ($this->availability->nightsForRoomTypes($roomTypes, $first, $last->addDay()) as $roomTypeId => $typeNights) {
            foreach ($typeNights as $night) {
                $date = $night->date->toDateString();

                if (in_array($date, $estimated, true)) {
                    $figures[$date][$roomTypeId] = [
                        'available' => max(0, $night->total - ($blocked[$date][$roomTypeId] ?? 0)),
                        'sold' => $nights[$date][$roomTypeId]['sold'] ?? 0,
                    ];
                }
            }
        }

        return $figures;
    }

    /**
     * The closed dates of the range with a snapshot of the property but none by room type.
     *
     * @return list<string>
     */
    private function estimatedDates(Property $property, ReportFilters $filters, ?CarbonImmutable $open): array
    {
        return array_values(DailyStatistic::query()
            ->where('property_id', $property->id)
            ->whereBetween('business_date', [$filters->from, $this->lastClosed($filters, $open)])
            ->whereNotExists(fn ($saved) => $saved->from('daily_room_type_statistics')
                ->whereColumn('daily_room_type_statistics.property_id', 'daily_statistics.property_id')
                ->whereColumn('daily_room_type_statistics.business_date', 'daily_statistics.business_date'))
            ->get(['business_date'])
            ->map(fn (DailyStatistic $statistic): string => $statistic->business_date->toDateString())
            ->all());
    }

    private function lastClosed(ReportFilters $filters, ?CarbonImmutable $open): string
    {
        return $open === null ? $filters->to : min($filters->to, $open->subDay()->toDateString());
    }

    /**
     * The grouping of the rows: Room type (the whole range), Day or Month.
     */
    private function group(ReportFilters $filters): ReportGroup
    {
        return $filters->group ?? ReportGroup::RoomType;
    }

    /**
     * "08 Dec 2026", "08 Dec 2026 (live)" for the open date, or "Dec 2026".
     */
    private function periodLabel(string $period, ReportGroup $group, bool $live): string
    {
        if ($group === ReportGroup::Month) {
            return CarbonImmutable::parse($period.'-01')->format('M Y');
        }

        $date = CarbonImmutable::parse($period)->format('d M Y');

        return $live ? __(':date (live)', ['date' => $date]) : $date;
    }

    /**
     * @param  list<OccupancyRoomTypeRow>  $rows
     * @return list<OccupancyRoomTypeRow>
     */
    private function ofSellUnit(array $rows, SellUnit $sellUnit): array
    {
        return array_values(array_filter($rows, fn (OccupancyRoomTypeRow $row): bool => $row->sell_unit === $sellUnit));
    }

    /**
     * @param  list<OccupancyRoomTypeRow>  $rows
     */
    private function sum(array $rows, ?string $label = null): ReportTotals
    {
        $available = array_sum(array_map(fn (OccupancyRoomTypeRow $row): int => $row->available, $rows));
        $sold = array_sum(array_map(fn (OccupancyRoomTypeRow $row): int => $row->sold, $rows));

        return new ReportTotals([
            'room_type' => null,
            'available' => $available,
            'sold' => $sold,
            'pax' => array_sum(array_map(fn (OccupancyRoomTypeRow $row): int => $row->pax, $rows)),
            'occupancy' => ReportFigures::percentOrNull($sold, $available),
        ], $label);
    }
}
