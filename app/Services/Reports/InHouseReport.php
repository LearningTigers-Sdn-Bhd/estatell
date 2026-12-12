<?php

namespace App\Services\Reports;

use App\Data\Reports\InHouseRow;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportTotals;
use App\Enums\RemarkKind;
use App\Models\Property;
use App\Models\ReservationUnit;
use App\Services\Reservations\ReservationRoomBox;
use App\Services\Reservations\UnitRules;
use Illuminate\Database\Eloquent\Builder;

/**
 * The reservation units that stay on one date: the Staying rule of `UnitRules` from and to that date, so the arrival
 * day counts and the departure day does not, and a day use counts on its date. Only Checked in and Checked out units
 * count. `unit_nights` is read only for the room or bed of that night. The total row sums adults and children and
 * counts the total, paid and balance of each reservation once. Meal plan and Dietary remarks are hidden by default, for
 * the kitchen.
 */
class InHouseReport implements HasTotals, Report
{
    public function __construct(
        private UnitReportRows $unitRows,
        private ReservationRoomBox $roomBox,
        private UnitRules $unitRules,
    ) {}

    /**
     * The units that stay on the date (`from`), without order or relations. The Guest list counts them with it.
     *
     * @return Builder<ReservationUnit>
     */
    public function query(Property $property, ReportFilters $filters): Builder
    {
        return $this->unitRules->staying($property, $filters->from, $filters->from);
    }

    /**
     * @param  list<int|string>|null  $rowKeys
     * @return list<InHouseRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        return $this->unitRows->rows(
            $this->query($property, $filters)
                ->with([
                    'reservation.remarks' => fn ($remarks) => $remarks->where('kind', RemarkKind::Dietary->value),
                    'remarks' => fn ($remarks) => $remarks->where('kind', RemarkKind::Dietary->value),
                    'ratePlan.inclusions' => fn ($inclusions) => $inclusions->whereNotNull('meal_period_id')->with('mealPeriod'),
                ])
                ->orderBy('id'),
            $rowKeys,
            fn (array $unitIds): array => $this->roomBox->assignmentsForUnitsOn($unitIds, $filters->from),
            fn (ReservationUnit $unit, ?string $room, array $money): InHouseRow => InHouseRow::fromModel($unit, $room, $money),
        );
    }

    /**
     * The sums of adults and children, and the total, paid and balance of each reservation once.
     *
     * @param  list<InHouseRow>  $rows
     */
    public function totals(array $rows): ReportTotals
    {
        return new ReportTotals([
            'reservation' => null,
            'guest' => null,
            'room' => null,
            'arrival' => null,
            'arrival_time' => null,
            'departure' => null,
            'departure_time' => null,
            'guests' => null,
            'adults' => array_sum(array_map(fn (InHouseRow $row): int => $row->adults, $rows)),
            'children' => array_sum(array_map(fn (InHouseRow $row): int => $row->children, $rows)),
            'company' => null,
            ...$this->unitRows->moneyTotals($rows),
        ]);
    }
}
