<?php

namespace App\Actions\Transportation;

use App\Enums\TransportChargeType;
use App\Models\ReservationUnit;
use App\Models\UnitTransportLeg;
use App\Models\User;

class ResyncLegCharges
{
    public function __construct(private SyncLegCharge $syncLegCharge) {}

    /**
     * Write the charge rows of each per person leg of a unit again, both modes, so a per guest fare follows a new party.
     * A leg whose charge is already posted is left alone, so it is never charged twice. Returns the refusal code of
     * `SyncLegCharge`, or null. Call it with the unit row locked, inside the caller's transaction. Replaced
     * `ResyncBoatFares` in step 11; road legs now follow the party too.
     */
    public function __invoke(User $actor, ReservationUnit $unit): ?string
    {
        $legs = UnitTransportLeg::query()
            ->where('reservation_unit_id', $unit->id)
            ->where('charge_type', TransportChargeType::PerPerson->value)
            ->with(['addOns.unitAddOn'])
            ->orderBy('id')
            ->get();

        foreach ($legs as $leg) {
            if ($leg->addOns->contains(fn ($link): bool => $link->unitAddOn->folio_line_id !== null)) {
                continue;
            }

            $result = ($this->syncLegCharge)($actor, $unit, $leg);

            if ($result->isRefused()) {
                return $result->refusal;
            }
        }

        return null;
    }
}
