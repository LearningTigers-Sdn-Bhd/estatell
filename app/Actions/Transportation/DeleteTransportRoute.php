<?php

namespace App\Actions\Transportation;

use App\Models\TransportRoute;
use App\Models\User;
use App\Services\Transportation\TransportRouteUsage;
use Illuminate\Support\Facades\DB;

class DeleteTransportRoute
{
    public function __construct(private TransportRouteUsage $usage) {}

    /**
     * Turn the route off and soft delete it. It leaves Settings and the pickers, and its departures leave Boat schedules;
     * past trips, sailings and reports keep its name, and the name is free again. Logs `transport_route.deleted`.
     * See docs/soft-delete.md.
     *
     * Returns a refusal, without writing or logging, while a departure of the route is on (`departure_on`) or an open
     * booking has a trip on it (`open_booking`).
     *
     * @return 'departure_on'|'open_booking'|null
     */
    public function __invoke(User $actor, TransportRoute $route): ?string
    {
        return DB::transaction(function () use ($actor, $route): ?string {
            $route = TransportRoute::query()->lockForUpdate()->findOrFail($route->id);

            if ($this->usage->hasActiveDeparture($route)) {
                return 'departure_on';
            }

            if ($this->usage->isUsedByOpenBooking($route)) {
                return 'open_booking';
            }

            $route->active = false;
            $route->save();
            $route->delete();

            activity()
                ->performedOn($route)
                ->causedBy($actor)
                ->event('transport_route.deleted')
                ->withProperties(['property_id' => $route->property_id, 'name' => $route->name, 'mode' => $route->mode->value])
                ->log('Transport route deleted');

            return null;
        });
    }
}
