<?php

namespace App\Services\Transportation;

use App\Models\ReservationUnit;
use App\Models\UnitTransportLegAddOn;

/**
 * The add-on rows a unit's legs added as their charge, both modes. Other modules leave these rows to
 * `ResyncLegCharges`. Replaced `BoatFareAddOns` in step 11.
 */
class LegChargeAddOns
{
    /**
     * @return list<int>
     */
    public function idsFor(ReservationUnit $unit): array
    {
        return array_values(array_map(intval(...), UnitTransportLegAddOn::query()
            ->whereHas('unitTransportLeg', fn ($legs) => $legs->where('reservation_unit_id', $unit->id))
            ->pluck('unit_add_on_id')
            ->all()));
    }
}
