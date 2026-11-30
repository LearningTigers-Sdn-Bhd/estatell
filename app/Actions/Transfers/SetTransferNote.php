<?php

namespace App\Actions\Transfers;

use App\Enums\TransportMode;
use App\Models\UnitTransportLeg;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Sets the note of a transfer from the Note field of the Transfers page. A blank note clears it. It keeps the tick,
 * the van and the time. A note that does not change writes and logs nothing. The same note shows on the reservation's
 * Transfers tab. See docs/24-transportation/06-land-transfers.md#run-sheet.
 */
class SetTransferNote
{
    public function __invoke(User $actor, UnitTransportLeg $transfer, ?string $note): void
    {
        $note = filled($note) ? trim((string) $note) : null;

        DB::transaction(function () use ($actor, $transfer, $note): void {
            $locked = UnitTransportLeg::query()->ofMode(TransportMode::Road)->with('reservationUnit.reservation')->lockForUpdate()->findOrFail($transfer->id);

            if ($locked->note === $note) {
                return;
            }

            $locked->forceFill(['note' => $note])->save();

            activity()
                ->performedOn($locked->reservationUnit->reservation)
                ->causedBy($actor)
                ->event('reservation.transfer_note_set')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'reservation_unit_id' => $locked->reservation_unit_id,
                    'direction' => $locked->direction->value,
                    'note' => $note,
                ])
                ->log('Transfer note set');
        });
    }
}
