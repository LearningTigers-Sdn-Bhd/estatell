<?php

namespace App\Actions\Transfers;

use App\Enums\TransportMode;
use App\Models\TransportCrewMember;
use App\Models\TransportVehicle;
use App\Models\UnitTransportLeg;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AssignTransfer
{
    public function __construct(private PlaceTransferOnRun $placeOnRun) {}

    /**
     * Pick the vehicle and the driver of one transfer on the run sheet, or none (null), which puts it on that van run
     * (`PlaceTransferOnRun`). Each must be an available one of the transfer's property. The charge does not change. A pick that changes nothing writes and logs nothing. Logs
     * `reservation.transfer_assigned`. See docs/24-transportation/06-land-transfers.md#run-sheet.
     */
    public function __invoke(User $actor, UnitTransportLeg $transfer, ?int $vehicleId, ?int $driverId): UnitTransferResult
    {
        return DB::transaction(function () use ($actor, $transfer, $vehicleId, $driverId): UnitTransferResult {
            $locked = UnitTransportLeg::query()->ofMode(TransportMode::Road)->with(['reservationUnit.reservation', 'transportRun.crew'])->lockForUpdate()->findOrFail($transfer->id);
            $run = $locked->transportRun;
            $currentVehicleId = $run?->vehicle_id;
            $currentDriverId = $run?->crew->first(fn (TransportCrewMember $member): bool => (bool) $member->pivot->in_charge)?->id;

            if ($vehicleId !== null && $vehicleId !== $currentVehicleId
                && ! TransportVehicle::query()->ofMode(TransportMode::Road)->where('property_id', $locked->property_id)->where('active', true)->whereKey($vehicleId)->exists()) {
                return UnitTransferResult::refused(UnitTransferResult::REFUSAL_VEHICLE_NOT_FOUND);
            }

            if ($driverId !== null && $driverId !== $currentDriverId
                && ! TransportCrewMember::query()->where('property_id', $locked->property_id)->where('active', true)->whereKey($driverId)->exists()) {
                return UnitTransferResult::refused(UnitTransferResult::REFUSAL_DRIVER_NOT_FOUND);
            }

            // Always placed again: a new pick-up time puts the transfer on another run even with the same picks.
            ($this->placeOnRun)($locked, $vehicleId, $driverId);

            if ($currentVehicleId === $vehicleId && $currentDriverId === $driverId) {
                return UnitTransferResult::done();
            }

            activity()
                ->performedOn($locked->reservationUnit->reservation)
                ->causedBy($actor)
                ->event('reservation.transfer_assigned')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'reservation_unit_id' => $locked->reservation_unit_id,
                    'direction' => $locked->direction->value,
                    'transfer_vehicle_id' => $vehicleId,
                    'transfer_driver_id' => $driverId,
                ])
                ->log(__(':direction vehicle and driver set.', ['direction' => $locked->direction->label(TransportMode::Road)]));

            return UnitTransferResult::done();
        });
    }
}
