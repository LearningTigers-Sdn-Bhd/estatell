<?php

namespace App\Services\Transfers;

use App\Data\Transfers\TransferRunRowData;
use App\Enums\TransportDirection;
use App\Enums\UnitStatus;
use App\Models\Property;
use App\Models\UnitTransfer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The run sheet of one date: every transfer in of units arriving that day and every transfer out of units leaving it,
 * for units that are Confirmed, CheckedIn or CheckedOut, sorted by pick-up time.
 * See docs/24-transportation/06-land-transfers.md#run-sheet.
 */
class TransferRunSheet
{
    /**
     * @return list<TransferRunRowData>
     */
    public function rows(Property $property, CarbonImmutable $date, bool $canViewGuest): array
    {
        return array_values($this->query($property, $date)
            ->with(['transportRoute', 'transportRun.crew', 'reservationUnit.reservation.booker'])
            ->get()
            ->map(fn (UnitTransfer $transfer): TransferRunRowData => TransferRunRowData::fromModel($transfer, $canViewGuest))
            ->all());
    }

    /**
     * The transfers of the date in run sheet order (pick-up time, then id). The Transfer manifest reads the same query,
     * so the sheet and its exports always list the same transfers.
     *
     * @return Builder<UnitTransfer>
     */
    public function query(Property $property, CarbonImmutable $date): Builder
    {
        $statuses = [UnitStatus::Confirmed->value, UnitStatus::CheckedIn->value, UnitStatus::CheckedOut->value];

        return UnitTransfer::query()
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
