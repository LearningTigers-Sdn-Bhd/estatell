<?php

namespace App\Services\Transfers;

use App\Data\Transfers\TransferRunRowData;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Enums\UnitStatus;
use App\Models\Property;
use App\Models\UnitTransportLeg;
use App\Services\Reservations\ReservationRoomBox;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The run sheet of one date: every transfer in of units arriving that day and every transfer out of units leaving it,
 * for units that are Confirmed, CheckedIn or CheckedOut, sorted by pick-up time.
 * See docs/24-transportation/06-land-transfers.md#run-sheet.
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

        return array_values($transfers
            ->map(fn (UnitTransportLeg $transfer): TransferRunRowData => TransferRunRowData::fromModel(
                $transfer,
                $rooms[$transfer->direction->value][$transfer->reservation_unit_id] ?? null,
                $canViewGuest,
            ))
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
