<?php

namespace App\Actions\Kiosk;

use App\Actions\FrontDesk\ReleaseUnitRooms;
use App\Actions\Reservations\SyncReservationStatus;
use App\Enums\UnitStatus;
use App\Events\ReservationChanged;
use App\Models\Folio;
use App\Models\KioskWalkInHold;
use App\Models\ReservationUnit;
use App\Services\Kiosk\KioskWalkInHolds;
use Illuminate\Support\Facades\DB;

class ReleaseExpiredKioskHold
{
    public function __construct(private KioskWalkInHolds $holds, private ReleaseUnitRooms $releaseRooms, private SyncReservationStatus $syncStatus) {}

    /**
     * Release an expired, unpaid walk-in with every room of its reservation, in one transaction, so a party never keeps only some
     * of its rooms. A payment on any folio of the reservation keeps them all. Returns false when nothing was released.
     */
    public function __invoke(KioskWalkInHold $hold): bool
    {
        return DB::transaction(function () use ($hold): bool {
            $reservationId = ReservationUnit::query()->where('property_id', $hold->property_id)->whereKey($hold->reservation_unit_id)->value('reservation_id');
            if ($reservationId === null) {
                return false;
            }
            $stays = ReservationUnit::query()->where('property_id', $hold->property_id)->where('reservation_id', $reservationId)->orderBy('id')->lockForUpdate()->get();
            $holds = KioskWalkInHold::query()->where('property_id', $hold->property_id)->whereIn('reservation_unit_id', $stays->modelKeys())->orderBy('id')->lockForUpdate()->get();
            $hold = $holds->firstWhere('id', $hold->id);
            $stay = $stays->firstWhere('id', $hold?->reservation_unit_id);
            if ($hold === null || $stay === null || $hold->released_at !== null || $hold->expires_at->isFuture() || $stay->status !== UnitStatus::Confirmed) {
                return false;
            }
            Folio::query()->where('property_id', $hold->property_id)->whereIn('reservation_unit_id', $stays->modelKeys())->orderBy('id')->lockForUpdate()->get();
            if ($this->holds->hasPayment($stay)) {
                return false;
            }

            foreach ($holds as $roomHold) {
                $roomStay = $stays->firstWhere('id', $roomHold->reservation_unit_id);
                if ($roomHold->released_at !== null || $roomStay === null || $roomStay->status !== UnitStatus::Confirmed) {
                    continue;
                }
                ($this->releaseRooms)($roomStay);
                $roomStay->forceFill(['status' => UnitStatus::Cancelled])->save();
                $roomHold->forceFill(['released_at' => now()])->save();
                event(ReservationChanged::forUnit($roomStay));
                activity()->performedOn($roomStay)->event('kiosk.hold_expired')
                    ->withProperties(['property_id' => $roomHold->property_id, 'kiosk_id' => $roomHold->kiosk_id])->log('Unpaid kiosk hold released');
            }
            ($this->syncStatus)($stay->reservation);

            return true;
        });
    }
}
