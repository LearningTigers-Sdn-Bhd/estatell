<?php

namespace App\Services\Reservations;

use App\Enums\RemarkKind;
use App\Models\Reservation;
use App\Models\ReservationRemark;
use App\Models\ReservationUnit;
use App\Models\ReservationUnitRemark;
use Illuminate\Support\Collection;

/**
 * The remarks a team reads for some units: the whole booking's first, then each unit's own, each text once, joined with
 * " · ". See docs/12-reservations/16-remarks.md.
 */
class UnitRemarks
{
    /**
     * Expects `remarks` of the reservation and of the units to be loaded.
     *
     * @param  iterable<ReservationUnit>  $units
     */
    public function text(Reservation $reservation, iterable $units, RemarkKind $kind): ?string
    {
        /** @var Collection<int, string> $bodies */
        $bodies = collect([$reservation->remarks, ...collect($units)->map(fn (ReservationUnit $unit) => $unit->remarks)])
            ->flatMap(fn (Collection $remarks) => $remarks
                ->filter(fn (ReservationRemark|ReservationUnitRemark $remark): bool => $remark->kind === $kind && $remark->body !== '')
                ->map(fn (ReservationRemark|ReservationUnitRemark $remark): string => $remark->body))
            ->unique()
            ->values();

        return $bodies->isEmpty() ? null : $bodies->implode(' · ');
    }
}
