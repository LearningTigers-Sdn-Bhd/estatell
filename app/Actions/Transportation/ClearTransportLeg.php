<?php

namespace App\Actions\Transportation;

use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Features\Transportation;
use App\Models\Property;
use App\Models\ReservationUnit;
use App\Models\TransportRun;
use App\Models\UnitTransportLeg;
use App\Models\User;
use App\Services\Transportation\RoadTransport;
use App\Services\Transportation\TransportLegAccess;
use Illuminate\Support\Facades\DB;

class ClearTransportLeg
{
    public function __construct(
        private TransportLegAccess $access,
        private SyncLegCharge $syncLegCharge,
    ) {}

    /**
     * Remove one leg ("Not set") and its unposted charge rows. A posted row stays on the folio, and the result says so.
     * The unit's expected time stays. A van run left with no leg is removed. A unit with no leg in that mode and
     * direction is done with nothing written; a mode that is off refuses. Logs `reservation.transport_leg_cleared`. Replaced `ClearBoatTrip` and
     * `ClearUnitTransfer` in step 11.
     *
     * `$part` names one part of a transfer in parts. The parts after it move down by one, so parts keep no gaps: clearing
     * part 1 of 2 makes part 2 the new part 1. See docs/24-transportation/11-multi-leg-transfers.md.
     */
    public function __invoke(?User $actor, ReservationUnit $unit, TransportMode $mode, TransportDirection $direction, int $part = 1): TransportLegResult
    {
        if (! Transportation::allows(Property::query()->findOrFail($unit->property_id), $mode)) {
            return TransportLegResult::refused(TransportLegResult::REFUSAL_MODE_OFF);
        }

        try {
            return DB::transaction(function () use ($actor, $unit, $mode, $direction, $part): TransportLegResult {
                $locked = ReservationUnit::query()->with('reservation')->lockForUpdate()->findOrFail($unit->id);
                $refusal = $this->access->refusalFor($locked, $mode, $direction);

                if ($refusal !== null) {
                    return TransportLegResult::refused($refusal);
                }

                $leg = UnitTransportLeg::query()
                    ->where('reservation_unit_id', $locked->id)
                    ->ofMode($mode)
                    ->where('direction', $direction->value)
                    ->where('part', $part)
                    ->first();

                if ($leg === null) {
                    return TransportLegResult::done();
                }

                $charge = ($this->syncLegCharge)($actor, $locked, $leg, clear: true);

                if ($charge->isRefused()) {
                    throw new TransportLegRefused((string) $charge->refusal);
                }

                $runId = $leg->transport_run_id;
                $leg->delete();
                $this->moveLaterPartsDown($locked, $mode, $direction, $part);

                if ($runId !== null && $mode->strategy()->runEndsWithLastLeg() && ! UnitTransportLeg::query()->where('transport_run_id', $runId)->exists()) {
                    TransportRun::query()->whereKey($runId)->where('mode', $mode->value)->delete();
                }

                activity()
                    ->performedOn($locked->reservation)
                    ->causedBy($actor)
                    ->event('reservation.transport_leg_cleared')
                    ->withProperties([
                        'property_id' => $locked->property_id,
                        'reservation_unit_id' => $locked->id,
                        'mode' => $mode->value,
                        'direction' => $direction->value,
                        'part' => $part,
                        'charge_type' => $leg->charge_type->value,
                    ])
                    ->log(__(':direction removed.', ['direction' => $mode === TransportMode::Road ? RoadTransport::partLabel($direction, $part) : $direction->label($mode)]));

                return TransportLegResult::done($charge->postedChargeKept);
            });
        } catch (TransportLegRefused $refused) {
            return TransportLegResult::refused($refused->refusal);
        }
    }

    /**
     * Part 3 becomes 2, then 4 becomes 3, one row at a time from the lowest, so the unique part never clashes on the way.
     */
    private function moveLaterPartsDown(ReservationUnit $unit, TransportMode $mode, TransportDirection $direction, int $part): void
    {
        UnitTransportLeg::query()
            ->where('reservation_unit_id', $unit->id)
            ->ofMode($mode)
            ->where('direction', $direction->value)
            ->where('part', '>', $part)
            ->orderBy('part')
            ->get()
            ->each(fn (UnitTransportLeg $later) => $later->update(['part' => $later->part - 1]));
    }
}
