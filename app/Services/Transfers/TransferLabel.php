<?php

namespace App\Services\Transfers;

use App\Enums\TransportDirection;
use App\Models\ReservationUnit;
use App\Models\UnitTransportLeg;

/**
 * A room's road transfer in one line, for the lists the desk reads: "10:30 · Sandakan Airport · AK 6231 · Shared".
 * The place is where the driver collects (In) or leaves (Out) the guest. Null when the room has no transfer that way.
 * See docs/24-transportation/06-land-transfers.md.
 */
class TransferLabel
{
    /**
     * Expects the unit's `transfers.transportRoute` loaded.
     */
    public function forUnit(ReservationUnit $unit, TransportDirection $direction): ?string
    {
        $transfer = $unit->transfers->first(fn (UnitTransportLeg $candidate): bool => $candidate->direction === $direction);

        if ($transfer === null) {
            return null;
        }

        return implode(' · ', array_filter([
            substr($transfer->pickup_time, 0, 5),
            $transfer->transportRoute->place,
            $transfer->flight_number,
            $transfer->charge_type->label($transfer->mode),
        ]));
    }
}
