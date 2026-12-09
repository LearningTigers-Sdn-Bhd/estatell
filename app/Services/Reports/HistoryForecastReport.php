<?php

namespace App\Services\Reports;

use App\Data\Reports\HistoryForecastRow;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportSection;
use App\Data\Reports\ReportTotals;
use App\Data\Shared\BadgeData;
use App\Enums\ForecastBasis;
use App\Enums\UnitStatus;
use App\Models\DailyStatistic;
use App\Models\Property;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\NightAudit\StatisticsCalculator;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * One row for each date of the range, past and future (Tanini's "Monthly statistics"). Read in a fixed number of
 * queries, whatever the range:
 *
 * - **Actual** (a closed date): the `daily_statistics` snapshot for rooms available, sold, pax, arrivals, departures,
 *   day use and no-shows, the complimentary nights of the units that stayed, and the ledger posted on the date. A closed date with no snapshot (before
 *   go-live) is left out, as on Occupancy.
 * - **Today** (the open business date) and **Forecast** (later dates): the books. Supply is the rooms and beds on sale
 *   (`RoomSupply`), sold and pax are the nights of the units that hold inventory, and the charges are what is
 *   posted so far plus `ChargeForecast` for what is not. A forecast date has no receipts and no no-shows.
 *
 * The rows fall in two sections, Actual and Today and forecast, each with its total. House use and out of order are the
 * blocked rooms and beds (`BlockedUnitCounts`).
 *
 * Room charges are the room revenue net of its discounts, extra charges every other charge (food and beverage, and the
 * rest), tax the tax lines.
 * Occupancy counts complimentary nights; ADR leaves them out (room charges over paid nights). RevPAR is room charges
 * over available. See docs/22-reports/04-history-and-forecast.md.
 */
class HistoryForecastReport implements HasSections, HasTotals, Report
{
    public function __construct(
        private CurrentBusinessDate $businessDate,
        private DailyRevenueQuery $ledger,
        private BookedNightCounts $nightCounts,
        private ChargeForecast $chargeForecast,
        private RoomSupply $roomSupply,
        private BookedMovementCounts $movements,
        private BlockedUnitCounts $blockedUnits,
        private StatisticsCalculator $statistics,
    ) {}

    /**
     * @param  list<int|string>|null  $rowKeys
     * @return list<HistoryForecastRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        $from = CarbonImmutable::parse($filters->from);
        $to = CarbonImmutable::parse($filters->to);
        $open = $this->businessDate->date($property);
        $firstForward = $open === null ? $from : $open->max($from);
        $lastActual = $open === null ? null : $open->subDay()->min($to);

        $rows = [
            ...($lastActual !== null && $lastActual->gte($from) ? $this->actualRows($property, $from, $lastActual) : []),
            ...($firstForward->lte($to) ? $this->forwardRows($property, $firstForward, $to, $open) : []),
        ];

        if ($rowKeys !== null) {
            $wanted = array_map('strval', $rowKeys);
            $rows = array_filter($rows, fn (HistoryForecastRow $row): bool => in_array($row->key, $wanted, true));
        }

        return array_values($rows);
    }

    /**
     * Sums of every count and amount. Occupancy, ADR and RevPAR are worked out again from the sums. It is the grand
     * total when the rows fall in both sections. No-shows have no total when every row is a forecast.
     *
     * @param  list<HistoryForecastRow>  $rows
     */
    public function totals(array $rows): ReportTotals
    {
        $available = array_sum(array_map(fn (HistoryForecastRow $row): int => $row->available, $rows));
        $sold = array_sum(array_map(fn (HistoryForecastRow $row): int => $row->sold, $rows));
        $dormAvailable = array_sum(array_map(fn (HistoryForecastRow $row): int => $row->dorm_available, $rows));
        $dormSold = array_sum(array_map(fn (HistoryForecastRow $row): int => $row->dorm_sold, $rows));
        $complimentary = array_sum(array_map(fn (HistoryForecastRow $row): int => $row->complimentary, $rows));
        $sum = fn (string $field): BigDecimal => array_reduce($rows, fn (BigDecimal $total, HistoryForecastRow $row): BigDecimal => $total->plus($row->{$field} ?? '0'), BigDecimal::zero());
        $count = fn (string $field): int => array_sum(array_map(fn (HistoryForecastRow $row): int => $row->{$field} ?? 0, $rows));
        $room = $sum('room_charges');
        $hasNoShows = array_filter($rows, fn (HistoryForecastRow $row): bool => $row->no_shows !== null) !== [];

        return new ReportTotals([
            'date' => null,
            'basis' => null,
            'available' => $available,
            'sold' => $sold,
            'complimentary' => $complimentary,
            'private_occupancy' => ReportFigures::percentOrNull($sold - $dormSold, $available - $dormAvailable),
            'dorm_occupancy' => ReportFigures::percentOrNull($dormSold, $dormAvailable),
            'occupancy' => ReportFigures::percent($sold, $available),
            'adr' => ReportFigures::perUnit($room, $sold - $complimentary),
            'revpar' => ReportFigures::perUnit($room, $available),
            'pax' => array_sum(array_map(fn (HistoryForecastRow $row): int => $row->pax, $rows)),
            'room_charges' => ReportFigures::money($room),
            'extra_charges' => ReportFigures::money($sum('extra_charges')),
            'tax' => ReportFigures::money($sum('tax')),
            'receipts' => ReportFigures::money($sum('receipts')),
            'arrivals' => $count('arrivals'),
            'departures' => $count('departures'),
            'day_use' => $count('day_use'),
            'no_shows' => $hasNoShows ? $count('no_shows') : null,
            'house_use' => $count('house_use'),
            'out_of_order' => $count('out_of_order'),
            'food_revenue' => ReportFigures::money($sum('food_revenue')),
            'other_revenue' => ReportFigures::money($sum('other_revenue')),
        ], count($this->blocks($rows)) > 1 ? __('Grand total') : null);
    }

    /**
     * Actual, then Today and forecast, each with its total. A range with only one of them has no total of its own: the
     * report total says the same.
     *
     * @param  list<HistoryForecastRow>  $rows
     * @return list<ReportSection>
     */
    public function sections(array $rows, ReportFilters $filters): array
    {
        $blocks = $this->blocks($rows);

        return array_map(fn (string $title): ReportSection => new ReportSection(
            title: $title,
            rowKeys: array_map(fn (HistoryForecastRow $row): string => $row->key, $blocks[$title]),
            totals: count($blocks) > 1 ? $this->totals($blocks[$title]) : null,
        ), array_keys($blocks));
    }

    /**
     * The rows by section title, without the sections that have none. The open date is not closed, so it is with the
     * forecast.
     *
     * @param  list<HistoryForecastRow>  $rows
     * @return array<string, non-empty-list<HistoryForecastRow>>
     */
    private function blocks(array $rows): array
    {
        $blocks = [];

        foreach ($rows as $row) {
            $blocks[$row->basis->value === ForecastBasis::Actual->value ? __('Actual') : __('Today and forecast')][] = $row;
        }

        return $blocks;
    }

    /**
     * @return list<HistoryForecastRow>
     */
    private function actualRows(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $ledger = $this->ledgerBetween($property, $from, $to);
        $receipts = $this->ledger->receiptsBetween($property, $from, $to);
        $complimentary = $this->nightCounts->between($property, $from, $to, [UnitStatus::CheckedIn, UnitStatus::CheckedOut]);
        $blocked = $this->blockedUnits->between($property, $from, $to, closed: true);

        return array_values(DailyStatistic::query()
            ->where('property_id', $property->id)
            ->whereBetween('business_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('business_date')
            ->get()
            ->map(function (DailyStatistic $statistic) use ($ledger, $receipts, $complimentary, $blocked): HistoryForecastRow {
                $date = $statistic->business_date->toDateString();

                return $this->row(
                    $date,
                    ForecastBasis::Actual,
                    $statistic->rooms_available + $statistic->beds_available,
                    $statistic->rooms_sold + $statistic->beds_sold,
                    $complimentary[$date]['complimentary'] ?? 0,
                    $statistic->in_house_guests,
                    $ledger[$date] ?? null,
                    $receipts[$date] ?? '0',
                    $statistic->arrivals,
                    $statistic->departures,
                    $statistic->day_use_sold,
                    $statistic->no_shows,
                    $blocked[$date] ?? null,
                    $statistic->beds_available,
                    $statistic->beds_sold,
                );
            })
            ->all());
    }

    /**
     * @return list<HistoryForecastRow>
     */
    private function forwardRows(Property $property, CarbonImmutable $from, CarbonImmutable $to, ?CarbonImmutable $open): array
    {
        $supply = $this->roomSupply->bySellUnit($property, $from, $to);
        $counts = $this->nightCounts->between($property, $from, $to, UnitStatus::holdingInventory());
        $movements = $this->movements->between($property, $from, $to);
        $blocked = $this->blockedUnits->between($property, $from, $to, closed: false);
        $forecast = $this->chargeForecast->between($property, $from, $to);
        $posted = $open !== null && $open->betweenIncluded($from, $to) ? $this->ledgerBetween($property, $open, $open) : [];
        $receipts = $open !== null && $open->betweenIncluded($from, $to) ? $this->ledger->receiptsBetween($property, $open, $open) : [];
        $rows = [];

        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            $date = $day->toDateString();
            $isToday = $open !== null && $day->isSameDay($open);
            $charges = $this->combine($posted[$date] ?? null, $forecast[$date] ?? null);

            $rows[] = $this->row(
                $date,
                $isToday ? ForecastBasis::Today : ForecastBasis::Forecast,
                ($supply[$date]['rooms'] ?? 0) + ($supply[$date]['beds'] ?? 0),
                $counts[$date]['sold'] ?? 0,
                $counts[$date]['complimentary'] ?? 0,
                $counts[$date]['pax'] ?? 0,
                $charges,
                $isToday ? ($receipts[$date] ?? '0') : null,
                $movements['arrivals'][$date] ?? 0,
                $movements['departures'][$date] ?? 0,
                $movements['day_use'][$date] ?? 0,
                $isToday ? $this->statistics->noShows($property, $day) : null,
                $blocked[$date] ?? null,
                $supply[$date]['beds'] ?? 0,
                $counts[$date]['beds'] ?? 0,
            );
        }

        return $rows;
    }

    /**
     * The posted room charges, extra charges and tax of each date. Room is the room revenue net of its discounts; extra
     * is every other charge and adjustment, and food the part of it on Food and beverage codes.
     *
     * @return array<string, array{room: BigDecimal, extra: BigDecimal, food: BigDecimal, tax: BigDecimal}>
     */
    private function ledgerBetween(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $room = $this->ledger->roomRevenueBetween($property, $from, $to);
        $food = $this->ledger->foodRevenueBetween($property, $from, $to);
        $totals = [];

        foreach ($this->ledger->bucketLinesBetween($property, $from, $to) as $line) {
            $totals[$line['date']] ??= ['room' => BigDecimal::zero(), 'extra' => BigDecimal::zero(), 'food' => BigDecimal::zero(), 'tax' => BigDecimal::zero()];
            $bucket = $line['kind'] === 'tax' ? 'tax' : 'extra';
            $totals[$line['date']][$bucket] = $totals[$line['date']][$bucket]->plus($line['amount']);
        }

        foreach ($room as $date => $amount) {
            $totals[$date] ??= ['room' => BigDecimal::zero(), 'extra' => BigDecimal::zero(), 'food' => BigDecimal::zero(), 'tax' => BigDecimal::zero()];
            $totals[$date]['room'] = $amount->getAmount();
            $totals[$date]['extra'] = $totals[$date]['extra']->minus($amount->getAmount());
        }

        foreach ($food as $date => $amount) {
            $totals[$date] ??= ['room' => BigDecimal::zero(), 'extra' => BigDecimal::zero(), 'food' => BigDecimal::zero(), 'tax' => BigDecimal::zero()];
            $totals[$date]['food'] = $amount->getAmount();
        }

        return $totals;
    }

    /**
     * @param  array{room: BigDecimal, extra: BigDecimal, food: BigDecimal, tax: BigDecimal}|null  $posted
     * @param  array{room: BigDecimal, extra: BigDecimal, food: BigDecimal, tax: BigDecimal}|null  $forecast
     * @return array{room: BigDecimal, extra: BigDecimal, food: BigDecimal, tax: BigDecimal}|null
     */
    private function combine(?array $posted, ?array $forecast): ?array
    {
        if ($posted === null || $forecast === null) {
            return $posted ?? $forecast;
        }

        return [
            'room' => $posted['room']->plus($forecast['room']),
            'extra' => $posted['extra']->plus($forecast['extra']),
            'food' => $posted['food']->plus($forecast['food']),
            'tax' => $posted['tax']->plus($forecast['tax']),
        ];
    }

    /**
     * @param  array{room: BigDecimal, extra: BigDecimal, food: BigDecimal, tax: BigDecimal}|null  $charges
     * @param  array{house_use: int, out_of_order: int}|null  $blocked
     */
    private function row(string $date, ForecastBasis $basis, int $available, int $sold, int $complimentary, int $pax, ?array $charges, ?string $receipts, int $arrivals, int $departures, int $dayUse, ?int $noShows, ?array $blocked, int $dormAvailable, int $dormSold): HistoryForecastRow
    {
        $room = $charges['room'] ?? BigDecimal::zero();
        $extra = $charges['extra'] ?? BigDecimal::zero();
        $food = $charges['food'] ?? BigDecimal::zero();

        return new HistoryForecastRow(
            key: $date,
            date: $date,
            basis: BadgeData::fromForecastBasis($basis),
            available: $available,
            sold: $sold,
            complimentary: $complimentary,
            occupancy: ReportFigures::percent($sold, $available),
            adr: ReportFigures::perUnit($room, $sold - $complimentary),
            revpar: ReportFigures::perUnit($room, $available),
            pax: $pax,
            room_charges: ReportFigures::money($room),
            extra_charges: ReportFigures::money($extra),
            tax: ReportFigures::money($charges['tax'] ?? BigDecimal::zero()),
            receipts: $receipts === null ? null : ReportFigures::money(BigDecimal::of($receipts)),
            arrivals: $arrivals,
            departures: $departures,
            day_use: $dayUse,
            no_shows: $noShows,
            house_use: $blocked['house_use'] ?? 0,
            out_of_order: $blocked['out_of_order'] ?? 0,
            food_revenue: ReportFigures::money($food),
            other_revenue: ReportFigures::money($extra->minus($food)),
            private_occupancy: ReportFigures::percentOrNull($sold - $dormSold, $available - $dormAvailable),
            dorm_occupancy: ReportFigures::percentOrNull($dormSold, $dormAvailable),
            dorm_available: $dormAvailable,
            dorm_sold: $dormSold,
        );
    }
}
