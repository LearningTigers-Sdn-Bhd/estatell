<?php

namespace App\Actions\Transfers;

use App\Enums\TransportMode;
use App\Models\ReservationUnit;
use App\Models\TransportCrewMember;
use App\Models\UnitTransportLeg;

class SyncTransfersToStay
{
    public function __construct(private PlaceTransferOnRun $placeOnRun) {}

    /**
     * Keep a unit's transfers on the van runs of their dates after its stay dates moved. A transfer sits on the unit's
     * arrival date (In) or departure date (Out); one on a van run moves to the run of the new date with the same vehicle
     * and driver. Called by the stay change Actions in their transaction, like `SyncBoatTripsToStay`.
     * See docs/24-transportation/09-transfers-page.md#vans-board-tab.
     */
    public function __invoke(ReservationUnit $unit): void
    {
        $transfers = UnitTransportLeg::query()->ofMode(TransportMode::Road)
            ->where('reservation_unit_id', $unit->id)
            ->whereNotNull('transport_run_id')
            ->with('transportRun.crew')
            ->orderBy('id')
            ->get();

        foreach ($transfers as $transfer) {
            $run = $transfer->transportRun;

            ($this->placeOnRun)(
                $transfer,
                $run?->vehicle_id,
                $run?->crew->first(fn (TransportCrewMember $member): bool => (bool) $member->pivot->in_charge)?->id,
            );
        }
    }
}
