<?php

namespace App\Actions\Transportation;

use App\Actions\Reservations\AddUnitAddOn;
use App\Actions\Reservations\RemoveUnitAddOn;
use App\Data\Reservations\NewAddOnData;
use App\Models\ReservationUnit;
use App\Models\UnitAddOn;
use App\Models\UnitTransportLeg;
use App\Models\UnitTransportLegAddOn;
use App\Models\User;
use App\Services\Rates\RatePlanIncludes;

class SyncLegCharge
{
    public function __construct(
        private AddUnitAddOn $addUnitAddOn,
        private RemoveUnitAddOn $removeUnitAddOn,
        private RatePlanIncludes $ratePlanIncludes,
    ) {}

    /**
     * Replace the charge rows of one leg, for both modes. Unposted rows are removed; a posted row is kept, and the result
     * says so. Then the leg's fare (`TransportStrategy::chargeItemId`: the departure's or route's per person fare, or
     * the route's private fare) is added as an undated add-on and linked to the leg, unless the rate plan includes it or
     * the room already has that item as an add-on of its own. Included and own boat add nothing. Pass `$clear` to only
     * remove. Call it inside the caller's transaction, with the unit row locked. Replaced `SyncBoatFare`,
     * `SyncTransferCharge` and the charter charge in step 11. See docs/24-transportation/07-transportation.md#fares.
     */
    public function __invoke(?User $actor, ReservationUnit $unit, UnitTransportLeg $leg, bool $clear = false): TransportLegResult
    {
        $links = UnitTransportLegAddOn::query()
            ->where('unit_transport_leg_id', $leg->id)
            ->with('unitAddOn')
            ->get();

        $postedChargeKept = $links->contains(fn (UnitTransportLegAddOn $link): bool => $link->unitAddOn->folio_line_id !== null);

        foreach ($links as $link) {
            if ($link->unitAddOn->folio_line_id !== null) {
                continue;
            }

            if (! ($this->removeUnitAddOn)($actor, $link->unitAddOn)) {
                return TransportLegResult::refused(TransportLegResult::REFUSAL_CHARGE_NOT_FOUND);
            }
        }

        $leg->loadMissing(['transportRoute', 'boatDeparture.route']);
        $chargeItemId = $clear ? null : $leg->mode->strategy()->chargeItemId($leg);

        if ($chargeItemId === null || $this->ratePlanIncludes->includesChargeItem($unit->rate_plan_id, $chargeItemId)) {
            return TransportLegResult::done($postedChargeKept);
        }

        $alreadyCharged = UnitAddOn::query()
            ->where('reservation_unit_id', $unit->id)
            ->where('charge_item_id', $chargeItemId)
            ->whereDoesntHave('legLinks')
            ->exists();

        if ($alreadyCharged) {
            return TransportLegResult::done($postedChargeKept);
        }

        $added = ($this->addUnitAddOn)($actor, $unit, new NewAddOnData(chargeItemId: $chargeItemId));

        if ($added->isRefused()) {
            return TransportLegResult::refused(TransportLegResult::REFUSAL_CHARGE_NOT_FOUND);
        }

        foreach ($added->addOns as $addOn) {
            UnitTransportLegAddOn::query()->create(['unit_transport_leg_id' => $leg->id, 'unit_add_on_id' => $addOn->id]);
        }

        return TransportLegResult::done($postedChargeKept);
    }
}
