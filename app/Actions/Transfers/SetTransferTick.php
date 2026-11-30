<?php

namespace App\Actions\Transfers;

use App\Enums\TransportMode;
use App\Models\UnitTransportLeg;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Ticks a transfer on the Transfers page: the guests of a Transfer in have arrived, or those of a Transfer out have
 * left. It records who ticked and when, and does not check anyone in or out. A transfer already in the wanted state is
 * not logged again. The boat trip tick (`SetBoatTripTick`) works the same way.
 * See docs/24-transportation/06-land-transfers.md#run-sheet.
 */
class SetTransferTick
{
    public function __invoke(User $actor, UnitTransportLeg $transfer, bool $ticked): void
    {
        DB::transaction(function () use ($actor, $transfer, $ticked): void {
            $locked = UnitTransportLeg::query()->ofMode(TransportMode::Road)->with('reservationUnit.reservation')->lockForUpdate()->findOrFail($transfer->id);

            if (($locked->ticked_at !== null) === $ticked) {
                return;
            }

            $locked->forceFill([
                'ticked_at' => $ticked ? now() : null,
                'ticked_by' => $ticked ? $actor->id : null,
            ])->save();

            activity()
                ->performedOn($locked->reservationUnit->reservation)
                ->causedBy($actor)
                ->event('reservation.transfer_ticked')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'reservation_unit_id' => $locked->reservation_unit_id,
                    'direction' => $locked->direction->value,
                    'ticked' => $ticked,
                ])
                ->log($ticked ? 'Transfer ticked' : 'Transfer unticked');
        });
    }
}
