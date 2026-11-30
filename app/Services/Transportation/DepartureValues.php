<?php

namespace App\Services\Transportation;

use App\Models\TransportDeparture;
use App\Models\TransportVehicle;

/**
 * A departure's effective seats, fare and default vehicle: its own value, else its route's. No screen or Action reads
 * those departure columns by hand. Load `route` (and `defaultBoat`, `route.defaultVehicle` for the vehicle) on lists.
 * See docs/24-transportation/07-transportation.md#data-model.
 */
class DepartureValues
{
    public function seats(TransportDeparture $departure): ?int
    {
        return $departure->seats ?? $departure->route->seats;
    }

    public function chargeItemId(TransportDeparture $departure): ?int
    {
        return $departure->charge_item_id ?? $departure->route->per_person_charge_item_id;
    }

    public function defaultVehicleId(TransportDeparture $departure): ?int
    {
        return $departure->default_vehicle_id ?? $departure->route->default_vehicle_id;
    }

    public function defaultVehicle(TransportDeparture $departure): ?TransportVehicle
    {
        return $departure->default_vehicle_id === null ? $departure->route->defaultVehicle : $departure->defaultBoat;
    }
}
