<?php

namespace App\Services\Transfers;

use App\Data\Transfers\TransferRunRowData;
use App\Data\Transfers\VanJobData;
use App\Enums\RunKind;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Enums\UnitStatus;
use App\Models\Property;
use App\Models\TransportRun;
use App\Models\UnitTransportLeg;
use App\Services\Reservations\ReservationRoomBox;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The run sheet of one date: every transfer in of units arriving that day and every transfer out of units leaving it,
 * for units that are Confirmed, CheckedIn or CheckedOut, sorted by pick-up time. Each part of a transfer in parts is its
 * own row, so each can go on its own van.
 * See docs/24-transportation/09-transfers-page.md#list-tab.
 */
class TransferRunSheet
{
    public function __construct(private ReservationRoomBox $roomBox) {}

    /**
     * @return list<TransferRunRowData>
     */
    public function rows(Property $property, CarbonImmutable $date, bool $canViewGuest): array
    {
        $transfers = $this->query($property, $date)
            ->with(['transportRoute', 'transportRun.crew', 'reservationUnit.reservation.booker', 'reservationUnit.roomType', 'reservationUnit.guests.guest'])
            ->get();
        $unitIds = fn (TransportDirection $direction): array => array_values(array_map(intval(...), $transfers
            ->where('direction', $direction)
            ->pluck('reservation_unit_id')
            ->unique()
            ->all()));
        $rooms = [
            TransportDirection::In->value => $this->roomBox->assignmentsForUnits($unitIds(TransportDirection::In)),
            TransportDirection::Out->value => $this->roomBox->lastNightAssignmentsForUnits($unitIds(TransportDirection::Out)),
        ];

        $partCounts = $this->partCounts($transfers);

        return array_values($transfers
            ->map(fn (UnitTransportLeg $transfer): TransferRunRowData => TransferRunRowData::fromModel(
                $transfer,
                $rooms[$transfer->direction->value][$transfer->reservation_unit_id] ?? null,
                $canViewGuest,
                $partCounts[$transfer->id] ?? 1,
            ))
            ->all());
    }

    /**
     * How many parts the transfer of each row has, keyed by transfer id. Every part of a transfer is on the same date,
     * so the date's rows hold them all.
     *
     * @param  iterable<UnitTransportLeg>  $transfers
     * @return array<int, int>
     */
    public function partCounts(iterable $transfers): array
    {
        $counts = [];

        foreach (collect($transfers)->groupBy(fn (UnitTransportLeg $transfer): string => $transfer->reservation_unit_id.'-'.$transfer->direction->value) as $parts) {
            foreach ($parts as $transfer) {
                $counts[$transfer->id] = $parts->count();
            }
        }

        return $counts;
    }

    /**
     * The van jobs of the date, by leave time. The Transfers page and the Transfer manifest both read them.
     * See docs/24-transportation/09-transfers-page.md#van-jobs.
     *
     * @return list<VanJobData>
     */
    public function jobs(Property $property, CarbonImmutable $date): array
    {
        return array_values(TransportRun::query()
            ->ofMode(TransportMode::Road)
            ->where('property_id', $property->id)
            ->whereDate('date', $date->toDateString())
            ->where('kind', RunKind::Job->value)
            ->with(['vehicle', 'crew'])
            ->orderBy('leaves_at')
            ->orderBy('id')
            ->get()
            ->map(fn (TransportRun $job): VanJobData => VanJobData::fromModel($job))
            ->all());
    }

    /**
     * The transfers of the date in run sheet order (pick-up time, then id). The Transfer manifest reads the same query,
     * so the sheet and its exports always list the same transfers.
     *
     * @return Builder<UnitTransportLeg>
     */
    public function query(Property $property, CarbonImmutable $date): Builder
    {
        $statuses = [UnitStatus::Confirmed->value, UnitStatus::CheckedIn->value, UnitStatus::CheckedOut->value];

        return UnitTransportLeg::query()->ofMode(TransportMode::Road)
            ->where('property_id', $property->id)
            ->whereHas('reservationUnit', fn (Builder $unit) => $unit->whereIn('status', $statuses))
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $in) => $in
                    ->where('direction', TransportDirection::In->value)
                    ->whereHas('reservationUnit', fn (Builder $unit) => $unit->whereDate('arrival_date', $date)))
                ->orWhere(fn (Builder $out) => $out
                    ->where('direction', TransportDirection::Out->value)
                    ->whereHas('reservationUnit', fn (Builder $unit) => $unit->whereDate('departure_date', $date))))
            ->orderBy('pickup_time')
            ->orderBy('id');
    }
}
