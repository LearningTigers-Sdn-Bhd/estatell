<?php

namespace App\Actions\Transfers;

use App\Enums\RunKind;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Models\TransportRun;
use App\Models\UnitTransportLeg;

class PlaceTransferOnRun
{
    /**
     * Put a transfer on the van run of its date, direction and pick-up time with this vehicle and driver, adding the run
     * when there is none. With neither a vehicle nor a driver the transfer is on no run. A run left with no transfer is
     * removed. Called inside the transfer Actions' transaction, after the transfer's route, time or dates changed or
     * staff picked a vehicle or driver. Picks are checked by the caller.
     * See docs/24-transportation/09-transfers-page.md#vans-board-tab.
     */
    public function __invoke(UnitTransportLeg $transfer, ?int $vehicleId, ?int $driverId): void
    {
        $oldRunId = $transfer->transport_run_id;
        $run = $vehicleId === null && $driverId === null ? null : $this->runFor($transfer, $vehicleId, $driverId);

        if ($run?->id !== $oldRunId) {
            $transfer->forceFill(['transport_run_id' => $run?->id])->save();
        }

        if ($oldRunId !== null && $oldRunId !== $run?->id && ! UnitTransportLeg::query()->ofMode(TransportMode::Road)->where('transport_run_id', $oldRunId)->exists()) {
            TransportRun::query()->whereKey($oldRunId)->where('mode', TransportMode::Road->value)->delete();
        }
    }

    private function runFor(UnitTransportLeg $transfer, ?int $vehicleId, ?int $driverId): TransportRun
    {
        $unit = $transfer->reservationUnit()->firstOrFail();
        $date = $transfer->direction === TransportDirection::In ? $unit->arrival_date : $unit->departure_date;

        $candidates = TransportRun::query()
            ->where('property_id', $transfer->property_id)
            ->where('mode', TransportMode::Road->value)
            ->whereDate('date', $date)
            ->where('direction', $transfer->direction->value)
            ->where('leaves_at', $transfer->pickup_time)
            ->when($vehicleId === null, fn ($query) => $query->whereNull('vehicle_id'), fn ($query) => $query->where('vehicle_id', $vehicleId))
            ->with('crew')
            ->orderBy('id')
            ->get();

        $run = $candidates->first(fn (TransportRun $candidate): bool => $candidate->crew->first(fn ($member): bool => (bool) $member->pivot->in_charge)?->id === $driverId);

        if ($run !== null) {
            return $run;
        }

        $run = TransportRun::query()->create([
            'property_id' => $transfer->property_id,
            'mode' => TransportMode::Road,
            'date' => $date,
            'kind' => RunKind::Guests,
            'direction' => $transfer->direction->value,
            'leaves_at' => $transfer->pickup_time,
            'vehicle_id' => $vehicleId,
        ]);

        if ($driverId !== null) {
            $run->crew()->attach($driverId, ['in_charge' => true]);
        }

        return $run;
    }
}
