<?php

namespace App\Services\Reports;

use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportSection;
use App\Data\Reports\ReservationRow;
use App\Data\Reservations\ReservationListFiltersData;
use App\Data\Reservations\ReservationListScope;
use App\Enums\ReservationGrouping;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Services\Reservations\ReservationDirectory;
use App\Services\Reservations\ReservationGroups;
use App\Services\Reservations\ReservationRoomBox;

/**
 * The reservations list as a report: one row per reservation, from the list query of `ReservationDirectory`, so the
 * list, the PDF and the spreadsheet keep the same reservations in the same order. The date range is the stay filter;
 * the tab, the other filters, the sort and the grouping come from `ReportFilters::$reservationList`.
 *
 * Grouped, the rows keep the list's group order: the PDF prints a heading per group and the spreadsheet a Group column.
 * Grouped by a room field, a row is one room, like the list. See docs/12-reservations/18-list-views.md#phase-4-group-by.
 */
class ReservationsReport implements HasSections, Report
{
    public function __construct(
        private ReservationDirectory $directory,
        private ReservationGroups $groups,
        private ReservationRoomBox $roomBox,
    ) {}

    /**
     * @param  list<int|string>|null  $rowKeys  Reservation ids. An id the filters do not keep is dropped; a kept id keeps
     *                                          all its rooms.
     * @return list<ReservationRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        $listFilters = ($filters->reservationList ?? new ReservationListFiltersData)->withStay($filters->from, $filters->to);

        return $this->rowsFor($property, $listFilters, $rowKeys);
    }

    /**
     * The rows of the list filters over one property or several (group mode), with the stay already set.
     *
     * @param  list<int|string>|null  $rowKeys  As in `rows()`.
     * @param  int|null  $limit  The most rows; null for every row.
     * @return list<ReservationRow>
     */
    public function rowsFor(Property|ReservationListScope $scope, ReservationListFiltersData $listFilters, ?array $rowKeys = null, ?int $limit = null): array
    {
        $reservations = $this->directory->all($scope, $listFilters, $limit);
        $listsRooms = $listFilters->groupBy->listsRooms();

        if ($rowKeys !== null) {
            $wanted = array_flip(array_map('intval', $rowKeys));
            $reservations = $reservations->filter(fn (Reservation $reservation): bool => isset($wanted[$reservation->id]))->values();
        }

        $headingByRow = [];

        foreach ($this->directory->allGroupHeadings($scope, $listFilters, $reservations) as $heading) {
            foreach ($heading->rowKeys as $key) {
                $headingByRow[$key] = $heading;
            }
        }

        $assigned = $listsRooms ? [] : $this->roomBox->assignmentsForUnits(array_values($reservations
            ->flatMap(fn (Reservation $reservation) => $reservation->units->map(fn (ReservationUnit $unit): int => $unit->id))
            ->all()));

        return array_values($reservations
            ->map(fn (Reservation $reservation): ReservationRow => ReservationRow::fromModel(
                $reservation,
                $assigned,
                $listsRooms ? $reservation->units->firstOrFail('id', $reservation->getAttribute('row_unit_id')) : null,
                $headingByRow[$this->groups->rowKey($reservation)] ?? null,
            ))
            ->all());
    }

    /**
     * One section per group, in the order of the rows, headed like the list ("Breakfast · 12 rooms · 20 adults").
     * Null when the list is not grouped, so the PDF prints one plain table.
     *
     * @param  list<ReservationRow>  $rows
     * @return list<ReportSection>|null
     */
    public function sections(array $rows, ReportFilters $filters): ?array
    {
        if (($filters->reservationList->groupBy ?? ReservationGrouping::None) === ReservationGrouping::None) {
            return null;
        }

        $sections = [];

        foreach ($rows as $row) {
            $last = array_key_last($sections);

            if ($last === null || $sections[$last]['title'] !== $row->group_title) {
                $sections[] = ['title' => $row->group_title, 'keys' => []];
                $last = array_key_last($sections);
            }

            $sections[$last]['keys'][] = $row->key;
        }

        return array_map(fn (array $section): ReportSection => new ReportSection((string) $section['title'], $section['keys']), $sections);
    }
}
