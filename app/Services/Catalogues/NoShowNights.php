<?php

namespace App\Services\Catalogues;

use App\Enums\PolicyScope;
use App\Enums\SystemTransactionCode;
use App\Models\ReservationUnit;
use App\Models\RoomRevenuePolicy;
use App\Models\UnitNight;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * The nights a no-show charges one by one. A Nightly policy keeps the rest of the stay held, also when it is Free: the
 * guest may still come on a later night. Whole stay charges every night once and releases the rooms, as before.
 * See docs/06-catalogues/06-room-revenue.md#nightly-no-show.
 */
class NoShowNights
{
    public function holdsStay(RoomRevenuePolicy $policy): bool
    {
        return $policy->code === SystemTransactionCode::NoShowRevenue && $policy->applies_to === PolicyScope::Nightly;
    }

    /**
     * The nights on or before `$upTo` that are not marked as missed yet, oldest first.
     *
     * @return Collection<int, UnitNight>
     */
    public function missed(ReservationUnit $unit, CarbonInterface $upTo): Collection
    {
        return $unit->nights()
            ->where('no_show', false)
            ->whereDate('date', '<=', $upTo->toDateString())
            ->orderBy('date')
            ->get();
    }
}
