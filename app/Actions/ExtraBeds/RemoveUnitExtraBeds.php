<?php

namespace App\Actions\ExtraBeds;

use App\Models\ReservationUnit;

class RemoveUnitExtraBeds
{
    /**
     * Delete every extra bed of a unit and its charges not posted yet, for a stay that turns into day use and has no
     * nights left. Call it inside the caller's transaction, with the unit row locked.
     */
    public function __invoke(ReservationUnit $unit): void
    {
        foreach ($unit->extraBeds()->get() as $bed) {
            $bed->addOns()->whereNull('folio_line_id')->delete();
            $bed->delete();
        }
    }
}
