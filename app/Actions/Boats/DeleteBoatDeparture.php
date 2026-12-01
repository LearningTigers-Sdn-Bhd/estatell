<?php

namespace App\Actions\Boats;

use App\Models\TransportDeparture;
use App\Models\TransportRoute;
use App\Models\TransportRun;
use App\Models\User;
use App\Services\Boats\BoatTripUsage;
use Illuminate\Support\Facades\DB;

class DeleteBoatDeparture
{
    public function __construct(private BoatTripUsage $boatTripUsage) {}

    /**
     * Delete a departure that no trip has ever used. A trip of any status refuses it (`departure_in_use`), and so does a
     * stored sailing of any date, for example a boat set on one date (`departure_has_sailings`), so the switch is the way
     * to stop using it. A route left with no departure is removed with it. The restrict foreign keys from the trips and the sailings are the database's own guard.
     */
    public function __invoke(User $actor, TransportDeparture $boatDeparture): BoatDepartureResult
    {
        return DB::transaction(function () use ($actor, $boatDeparture): BoatDepartureResult {
            $boatDeparture = TransportDeparture::query()->lockForUpdate()->findOrFail($boatDeparture->id);

            if ($this->boatTripUsage->isUsed($boatDeparture)) {
                return BoatDepartureResult::refused(BoatDepartureResult::REFUSAL_DEPARTURE_IN_USE);
            }

            if (TransportRun::query()->where('property_id', $boatDeparture->property_id)->where('transport_departure_id', $boatDeparture->id)->exists()) {
                return BoatDepartureResult::refused(BoatDepartureResult::REFUSAL_DEPARTURE_HAS_SAILINGS);
            }

            $propertyId = $boatDeparture->property_id;
            $direction = $boatDeparture->direction->value;
            $leavesAt = substr($boatDeparture->leaves_at, 0, 5);

            $routeId = $boatDeparture->transport_route_id;
            $boatDeparture->delete();

            if (! TransportDeparture::query()->where('transport_route_id', $routeId)->exists()) {
                TransportRoute::query()->whereKey($routeId)->forceDelete();
            }

            activity()
                ->causedBy($actor)
                ->event('boat_departure.deleted')
                ->withProperties(['property_id' => $propertyId, 'direction' => $direction, 'leaves_at' => $leavesAt])
                ->log('Boat departure deleted');

            return BoatDepartureResult::done();
        });
    }
}
