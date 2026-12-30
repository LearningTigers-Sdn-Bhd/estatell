<?php

namespace App\Actions\Folio;

use App\Enums\FolioStatus;
use App\Enums\UnitStatus;
use App\Models\Folio;
use App\Models\ReservationUnit;
use App\Models\User;
use App\Services\Folio\FolioOwner;
use App\Services\Folio\RoundingWithoutCharges;

class RemoveRoundingWithoutCharges
{
    public function __construct(
        private RoundingWithoutCharges $roundingWithoutCharges,
        private ReverseLine $reverseLine,
    ) {}

    /**
     * Reverse the roundings a cancelled or no-show unit leaves with no charge to round: on its own Open folios, and on
     * every Open folio of the reservation when no unit is live any more. `CancelUnit` and `MarkNoShow` call it inside
     * their transaction, after the fee, the status and the facility bookings. Each reversal logs
     * `folio.rounding_removed`. A null actor is the guest or the system. See docs/13-folio/10-rounding.md#cancel-and-no-show.
     */
    public function __invoke(?User $actor, ReservationUnit $unit, string $postingDate): void
    {
        $hasLiveUnit = ReservationUnit::query()
            ->where('reservation_id', $unit->reservation_id)
            ->whereNotIn('status', [UnitStatus::Cancelled, UnitStatus::NoShow])
            ->exists();
        $folios = Folio::query()
            ->where('reservation_id', $unit->reservation_id)
            ->where('status', FolioStatus::Open)
            ->when($hasLiveUnit, fn ($query) => $query->where('reservation_unit_id', $unit->id))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($folios as $folio) {
            foreach ($this->roundingWithoutCharges->lines($folio) as $line) {
                $reversal = $this->reverseLine->post($actor, $line, $postingDate, null)[0];

                activity()
                    ->performedOn(app(FolioOwner::class)->of($folio))
                    ->causedBy($actor)
                    ->event('folio.rounding_removed')
                    ->withProperties([
                        'property_id' => $folio->property_id,
                        'folio_id' => $folio->id,
                        'folio_line_id' => $line->id,
                        'reversal_line_id' => $reversal->id,
                        'amount' => $reversal->amount,
                        'posting_date' => $postingDate,
                    ])
                    ->log('Rounding removed from folio');
            }
        }
    }
}
