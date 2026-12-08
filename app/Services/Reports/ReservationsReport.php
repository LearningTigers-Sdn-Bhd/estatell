<?php

namespace App\Services\Reports;

use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReservationRow;
use App\Data\Reservations\ReservationListFiltersData;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Services\Reservations\ReservationDirectory;
use App\Services\Reservations\ReservationRoomBox;

/**
 * The reservations list as a report: one row per reservation, from the list query of `ReservationDirectory`, so the
 * list, the PDF and the spreadsheet keep the same reservations in the same order. The date range is the stay filter;
 * the tab, the other filters and the sort come from `ReportFilters::$reservationList`.
 * See docs/12-reservations/18-list-views.md#phase-2-fields-and-export.
 */
class ReservationsReport implements Report
{
    public function __construct(
        private ReservationDirectory $directory,
        private ReservationRoomBox $roomBox,
    ) {}

    /**
     * @param  list<int|string>|null  $rowKeys  Reservation ids. An id the filters do not keep is dropped.
     * @return list<ReservationRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        $listFilters = ($filters->reservationList ?? new ReservationListFiltersData)->withStay($filters->from, $filters->to);
        $reservations = $this->directory->all($property, $listFilters);

        if ($rowKeys !== null) {
            $wanted = array_flip(array_map('intval', $rowKeys));
            $reservations = $reservations->filter(fn (Reservation $reservation): bool => isset($wanted[$reservation->id]))->values();
        }

        $reservations->load('remarks')->loadMissing(['company', 'salesPerson', 'marketSegment', 'units.ratePlan.inclusions.mealPeriod']);
        $assigned = $this->roomBox->assignmentsForUnits(array_values($reservations
            ->flatMap(fn (Reservation $reservation) => $reservation->units->map(fn (ReservationUnit $unit): int => $unit->id))
            ->all()));

        return array_values($reservations
            ->map(fn (Reservation $reservation): ReservationRow => ReservationRow::fromModel($reservation, $assigned))
            ->all());
    }
}
