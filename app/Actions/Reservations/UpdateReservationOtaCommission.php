<?php

namespace App\Actions\Reservations;

use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UpdateReservationOtaCommission
{
    /**
     * Keep the commission the OTA charges on the booking, as its newest message says. It changes no money in estatell:
     * owner statements still use the booking source's percentage (decided 2026-12-18). The same amount is not a change:
     * nothing is written or logged. See docs/21-channels/05-booking-ingestion.md.
     */
    public function __invoke(User $actor, Reservation $reservation, ?string $otaCommission): void
    {
        DB::transaction(function () use ($actor, $reservation, $otaCommission): void {
            $locked = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            $old = $locked->ota_commission;

            if ($old === $otaCommission) {
                return;
            }

            $locked->forceFill(['ota_commission' => $otaCommission])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('reservation.ota_commission_updated')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'old' => ['ota_commission' => $old],
                    'new' => ['ota_commission' => $locked->ota_commission],
                ])
                ->log('Reservation OTA commission updated');

            $reservation->setRawAttributes($locked->getAttributes(), true);
        });
    }
}
