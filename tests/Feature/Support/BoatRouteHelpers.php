<?php

use App\Enums\TransportMode;
use App\Models\Property;
use App\Models\TransportRoute;

/**
 * The property's boat route of that name, added when missing. `TransportDeparture::factory()` puts a departure on the route of
 * its pick-up point ("Kuala Besut jetty" by default) the same way, so a test and its factory departures share the route.
 */
function boatRoute(Property $property, string $name = 'Kuala Besut jetty'): TransportRoute
{
    return TransportRoute::query()->firstOrCreate(
        ['property_id' => $property->id, 'mode' => TransportMode::Boat, 'name' => $name],
        ['place' => $name, 'active' => true],
    );
}
