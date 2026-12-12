<?php

namespace App\Actions\Reservations;

use App\Enums\RemarkKind;
use App\Models\ReservationUnit;
use App\Models\ReservationUnitRemark;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SaveUnitRemarks
{
    /**
     * Replace the notes and the remarks of one unit with the given ones; what is left out is removed. The notes and
     * remarks of the whole booking stay. It works on closed units too, because it changes no money. Logs
     * `reservation.unit_remarks_updated` with what changed (`notes` or a kind), never the text: a dietary remark can be
     * health information. A save that changes nothing is not logged. See docs/12-reservations/16-remarks.md.
     *
     * @param  array<string, string>  $remarks  The trimmed text of each `RemarkKind` value that has one.
     */
    public function __invoke(User $actor, ReservationUnit $unit, ?string $notes, array $remarks): void
    {
        DB::transaction(function () use ($actor, $unit, $notes, $remarks): void {
            $locked = ReservationUnit::query()->lockForUpdate()->findOrFail($unit->id);
            $notes = trim((string) $notes) === '' ? null : trim((string) $notes);
            $existing = $locked->remarks()->get()->keyBy(fn (ReservationUnitRemark $remark): string => $remark->kind->value);
            $changed = [];

            if ($locked->notes !== $notes) {
                $changed[] = 'notes';
                $locked->forceFill(['notes' => $notes])->save();
            }

            foreach (RemarkKind::cases() as $kind) {
                $old = $existing->get($kind->value);
                $new = $remarks[$kind->value] ?? null;

                if ($old?->body === $new) {
                    continue;
                }

                $changed[] = $kind->value;

                if ($new === null) {
                    $old?->delete();
                } elseif ($old !== null) {
                    $old->update(['body' => $new]);
                } else {
                    $remark = new ReservationUnitRemark(['kind' => $kind, 'body' => $new]);
                    $remark->forceFill(['property_id' => $locked->property_id, 'reservation_unit_id' => $locked->id])->save();
                }
            }

            if ($changed === []) {
                return;
            }

            activity()
                ->performedOn($locked->reservation()->firstOrFail())
                ->causedBy($actor)
                ->event('reservation.unit_remarks_updated')
                ->withProperties(['property_id' => $locked->property_id, 'reservation_unit_id' => $locked->id, 'kinds' => $changed])
                ->log('Room notes updated');
        });

        $unit->refresh();
    }
}
