<?php

namespace App\Services\Transportation;

use App\Enums\ReservationStatus;
use App\Models\Property;
use App\Models\TransportDeparture;
use App\Models\TransportRoute;
use App\Models\UnitTransportLeg;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reads what keeps a route from being deleted: its departures that are on, and the open (Confirmed or In house)
 * bookings with a trip on it, through the route itself (a road trip or a charter) or one of its departures.
 * See docs/24-transportation/03-routes.md.
 */
class TransportRouteUsage
{
    /**
     * Departures that are on, per route, keyed by route id.
     *
     * @return array<int, int>
     */
    public function activeDepartureCounts(Property $property): array
    {
        return TransportDeparture::query()
            ->where('property_id', $property->id)
            ->where('active', true)
            ->selectRaw('transport_route_id, count(*) as departures')
            ->groupBy('transport_route_id')
            ->get()
            ->mapWithKeys(fn (TransportDeparture $row): array => [(int) $row->transport_route_id => (int) $row->getAttribute('departures')])
            ->all();
    }

    /**
     * Open bookings with a trip on each route, keyed by route id.
     *
     * @return array<int, int>
     */
    public function openBookingCounts(Property $property): array
    {
        $counts = [];

        $this->openLegs($property)
            ->leftJoin('transport_departures', 'transport_departures.id', '=', 'unit_transport_legs.transport_departure_id')
            ->selectRaw('coalesce(unit_transport_legs.transport_route_id, transport_departures.transport_route_id) as route_id, reservation_units.reservation_id')
            ->distinct()
            ->toBase()
            ->get()
            ->each(function (object $row) use (&$counts): void {
                if ($row->route_id !== null) {
                    $counts[(int) $row->route_id] = ($counts[(int) $row->route_id] ?? 0) + 1;
                }
            });

        return $counts;
    }

    public function hasActiveDeparture(TransportRoute $route): bool
    {
        return TransportDeparture::query()->where('transport_route_id', $route->id)->where('active', true)->exists();
    }

    public function isUsedByOpenBooking(TransportRoute $route): bool
    {
        $property = Property::query()->findOrFail($route->property_id);

        return $this->openLegs($property)
            ->where(fn (Builder $query) => $query
                ->where('unit_transport_legs.transport_route_id', $route->id)
                ->orWhereIn('unit_transport_legs.transport_departure_id', TransportDeparture::query()->select('id')->where('transport_route_id', $route->id)))
            ->exists();
    }

    /** @return Builder<UnitTransportLeg> */
    private function openLegs(Property $property): Builder
    {
        return UnitTransportLeg::query()
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_transport_legs.reservation_unit_id')
            ->join('reservations', 'reservations.id', '=', 'reservation_units.reservation_id')
            ->where('unit_transport_legs.property_id', $property->id)
            ->whereIn('reservations.status', ReservationStatus::openCases());
    }
}
