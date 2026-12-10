<?php

namespace App\Services\Transfers;

use App\Enums\TransportDirection;
use App\Models\ReservationUnit;
use App\Models\UnitTransportLeg;

/**
 * A room's road transfer in one line, for the lists the desk reads: "10:30 · Sandakan Airport · AK 6231 · Shared".
 * The place is where the driver collects (In) or leaves (Out) the guest. Null when the room has no transfer that way.
 * A transfer in parts reads from the guest's side: the first part's pick-up time and type, the place the guest is
 * collected (In, the first part) or left (Out, the last part), and "2 parts".
 * See docs/24-transportation/06-legs.md and docs/24-transportation/11-multi-leg-transfers.md.
 */
class TransferLabel
{
    /**
     * Expects the unit's `transfers.transportRoute` loaded.
     */
    public function forUnit(ReservationUnit $unit, TransportDirection $direction): ?string
    {
        $parts = $unit->transfers
            ->filter(fn (UnitTransportLeg $candidate): bool => $candidate->direction === $direction)
            ->sortBy('part')
            ->values();

        if ($parts->isEmpty()) {
            return null;
        }

        $first = $parts->first();
        $guestSide = $direction === TransportDirection::In ? $first : $parts->last();

        return implode(' · ', array_filter([
            substr($first->pickup_time, 0, 5),
            $guestSide->transportRoute->place,
            $guestSide->flight_number,
            $first->charge_type->label($first->mode),
            $parts->count() > 1 ? __(':count parts', ['count' => $parts->count()]) : null,
        ]));
    }
}
