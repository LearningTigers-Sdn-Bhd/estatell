<?php

namespace App\Actions\ExtraBeds;

use App\Models\UnitExtraBed;

class ClearExtraBedGuest
{
    /**
     * Forget who sleeps on an extra bed, for a guest who moves to another room. `MoveGuestToUnit` calls it inside its
     * transaction. The bed stays in its room.
     */
    public function __invoke(int $unitGuestId): void
    {
        UnitExtraBed::query()->where('unit_guest_id', $unitGuestId)->update(['unit_guest_id' => null]);
    }
}
