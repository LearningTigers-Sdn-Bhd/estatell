<?php

namespace App\Services\Reports;

use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportSection;
use App\Data\Reports\ReportTotals;
use App\Data\Reports\TransferManifestRow;
use App\Enums\PermissionEnum;
use App\Enums\Tone;
use App\Enums\TransportDirection;
use App\Models\Property;
use App\Models\UnitTransportLeg;
use App\Services\Guests\GuestParty;
use App\Services\Reservations\ReservationRoomBox;
use App\Services\Transfers\ActivityTrips;
use App\Services\Transfers\TransferRunSheet;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;

/**
 * The road transfers and activity trips (one row per booking, `activity-{booking id}`) of one date or a range for the
 * drivers: the run sheet's transfers (`TransferRunSheet::query()`), by
 * date and pick-up time, or in the order of the selected transfers the Transfers page sends (its filters and sort). Each
 * date has one section per vehicle and driver and a last section for the transfers with neither set. Guest names
 * and phones need `guests.view`, as on the run sheet. Each part of a transfer in parts is its own row, with its part
 * and handover note.
 * See docs/24-transportation/10-manifests.md#transfer-manifest.
 */
class TransferManifestReport implements HasNote, HasSections, HasTotals, Report
{
    public function __construct(
        private TransferRunSheet $runSheet,
        private ReservationRoomBox $roomBox,
        private GuestParty $guestParty,
        private ActivityTrips $activityTrips,
    ) {}

    /**
     * The transfers of the dates, by date and pick-up time; with `$rowKeys`, only those transfers, in the order of the
     * keys (the order the Transfers page shows them).
     *
     * @param  list<int|string>|null  $rowKeys  Transfer ids.
     * @return list<TransferManifestRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        $from = CarbonImmutable::parse($filters->from);
        $to = CarbonImmutable::parse($filters->to);
        $isTripKey = fn (int|string $key): bool => str_starts_with((string) $key, TransferManifestRow::ACTIVITY_KEY_PREFIX);
        $ids = $rowKeys === null ? null : array_values(array_map(intval(...), array_filter($rowKeys, fn (int|string $key): bool => ! $isTripKey($key))));
        $withTrips = $rowKeys === null || array_filter($rowKeys, $isTripKey) !== [];
        $transfers = $this->runSheet->inDateOrder($this->runSheet->query($property, $from, $to)
            ->when($ids !== null, fn ($query) => $query->whereIn('id', $ids))
            ->with(['transportRoute', 'transportRun.vehicle', 'transportRun.crew', 'reservationUnit.reservation.booker', 'reservationUnit.roomType', 'reservationUnit.guests.guest'])
            ->get());

        $unitIds = fn (TransportDirection $direction): array => array_values(array_map(intval(...), $transfers
            ->where('direction', $direction)
            ->pluck('reservation_unit_id')
            ->unique()
            ->all()));
        $rooms = [
            TransportDirection::In->value => $this->roomBox->assignmentsForUnits($unitIds(TransportDirection::In)),
            TransportDirection::Out->value => $this->roomBox->lastNightAssignmentsForUnits($unitIds(TransportDirection::Out)),
        ];
        $canViewGuest = Auth::user()?->can(PermissionEnum::GuestsView->value) ?? false;
        $partCounts = $this->runSheet->partCounts($rowKeys === null
            ? $transfers
            : $this->runSheet->query($property, $from, $to)->with('reservationUnit')->get(['id', 'reservation_unit_id', 'direction']));

        $rows = array_values($transfers
            ->map(function (UnitTransportLeg $transfer) use ($rooms, $canViewGuest, $partCounts): TransferManifestRow {
                $date = TransferRunSheet::dateOf($transfer);

                return TransferManifestRow::fromModel(
                    $transfer,
                    $transfer->reservationUnit,
                    $rooms[$transfer->direction->value][$transfer->reservation_unit_id] ?? null,
                    $canViewGuest,
                    $canViewGuest ? $this->guestParty->line([$transfer->reservationUnit], CarbonImmutable::parse($date), $transfer->reservationUnit->reservation->booker) : null,
                    $partCounts[$transfer->id] ?? 1,
                    $date,
                );
            })
            ->all());
        $rows = [...$rows, ...($withTrips ? $this->activityRows($property, $from, $to, $canViewGuest) : [])];

        return $this->ordered($rows, $rowKeys);
    }

    /**
     * The rows by date and pick-up time (the sort is stable, so the legs keep their run order within a time), or, when
     * the page sent keys, only those rows in the order of the keys.
     *
     * @param  list<TransferManifestRow>  $rows
     * @param  list<int|string>|null  $rowKeys
     * @return list<TransferManifestRow>
     */
    private function ordered(array $rows, ?array $rowKeys): array
    {
        if ($rowKeys === null) {
            usort($rows, fn (TransferManifestRow $a, TransferManifestRow $b): int => [$a->date, $a->pickup] <=> [$b->date, $b->pickup]);

            return $rows;
        }

        $position = array_flip(array_map(strval(...), $rowKeys));
        $rows = array_values(array_filter($rows, fn (TransferManifestRow $row): bool => isset($position[(string) $row->key])));
        usort($rows, fn (TransferManifestRow $a, TransferManifestRow $b): int => $position[(string) $a->key] <=> $position[(string) $b->key]);

        return $rows;
    }

    /**
     * One row per booking of each activity trip of the dates, in trip order.
     *
     * @return list<TransferManifestRow>
     */
    private function activityRows(Property $property, CarbonImmutable $from, CarbonImmutable $to, bool $canViewGuest): array
    {
        $rows = [];

        foreach ($this->activityTrips->withRuns($property, $from, $to, $canViewGuest) as ['trip' => $trip, 'run' => $run]) {
            foreach ($trip->bookings as $booking) {
                $rows[] = TransferManifestRow::fromActivityTrip($trip, $booking, $run, $property->name);
            }
        }

        return $rows;
    }

    /**
     * One section for each vehicle and driver, in the order of their first row, then one for the transfers with
     * neither set. Over more than one date, each date has its own sections, and their titles start with the date.
     *
     * @param  list<TransferManifestRow>  $rows
     * @return list<ReportSection>
     */
    public function sections(array $rows, ReportFilters $filters): array
    {
        $manyDates = $filters->from !== $filters->to;
        $days = [];

        foreach ($rows as $row) {
            $days[$row->date][$row->vehicle_id === null && $row->driver_id === null ? 'not-set' : "{$row->vehicle_id}-{$row->driver_id}"][] = $row;
        }

        $sections = [];

        foreach ($days as $date => $groups) {
            if (isset($groups['not-set'])) {
                $notSet = $groups['not-set'];
                unset($groups['not-set']);
                $groups['not-set'] = $notSet;
            }

            foreach ($groups as $group) {
                $first = $group[0];
                $guests = array_sum(array_map(fn (TransferManifestRow $row): int => $row->total, $group));
                $isNotSet = $first->vehicle_id === null && $first->driver_id === null;
                $title = $isNotSet
                    ? __('Vehicle and driver not set')
                    : ($first->vehicle ?? __('Vehicle not set')).' · '.($first->driver ?? __('Driver not set'));

                $sections[] = new ReportSection(
                    title: $manyDates ? CarbonImmutable::parse((string) $date)->format('D j M').' · '.$title : $title,
                    rowKeys: array_map(fn (TransferManifestRow $row): int|string => $row->key, $group),
                    subtotal: trans_choice(':count transfer|:count transfers', count($group)).' · '.__(':count pax', ['count' => $guests]),
                    tone: $isNotSet ? Tone::Warning : null,
                );
            }
        }

        return $sections;
    }

    /**
     * Whom the driver calls: the lodge's duty manager and emergency phones from the hotel information settings, or null
     * when neither is set. Printed under the title of the PDF.
     */
    public function note(Property $property, ReportFilters $filters): ?string
    {
        $settings = $property->loadMissing('settings')->settings;
        $phones = array_filter([
            $settings?->duty_manager_phone === null ? null : __('Duty manager :phone', ['phone' => $settings->duty_manager_phone]),
            $settings?->emergency_phone === null ? null : __('Emergency :phone', ['phone' => $settings->emergency_phone]),
        ]);

        return $phones === [] ? null : __('In an emergency, call: :phones', ['phones' => implode(' · ', $phones)]);
    }

    /**
     * The adults, children, total guests and bags of the rows.
     *
     * @param  list<TransferManifestRow>  $rows
     */
    public function totals(array $rows): ReportTotals
    {
        return new ReportTotals([
            'pickup' => null,
            'direction' => null,
            'part' => null,
            'route' => null,
            'place' => null,
            'handover' => null,
            'unit' => null,
            'lead_guest' => null,
            'phone' => null,
            'party' => null,
            'adults' => array_sum(array_map(fn (TransferManifestRow $row): int => $row->adults, $rows)),
            'children' => array_sum(array_map(fn (TransferManifestRow $row): int => $row->children, $rows)),
            'total' => array_sum(array_map(fn (TransferManifestRow $row): int => $row->total, $rows)),
            'bags' => array_sum(array_map(fn (TransferManifestRow $row): int => $row->bags ?? 0, $rows)),
            'flight' => null,
            'mode' => null,
            'vehicle' => null,
            'driver' => null,
            'reservation' => null,
            'note' => null,
        ]);
    }
}
