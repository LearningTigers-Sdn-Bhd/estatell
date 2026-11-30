<?php

namespace App\Actions\Boats;

use App\Enums\TransportMode;
use App\Models\Property;
use App\Models\TransportRoute;

class ResolveBoatRoute
{
    /**
     * The boat route of a pick-up point, added when the property has none yet. A boat route is named after its pick-up
     * point, ignoring case and spaces at the ends; no pick-up point means "Main jetty". Called inside the departure
     * Actions' transaction. See docs/24-transportation/07-transportation.md#data-migration.
     */
    public function __invoke(Property $property, ?string $pickupPoint): TransportRoute
    {
        $name = mb_substr(filled($pickupPoint) ? trim($pickupPoint) : 'Main jetty', 0, 60);

        $route = TransportRoute::query()
            ->ofMode(TransportMode::Boat)
            ->where('property_id', $property->id)
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->first();

        return $route ?? TransportRoute::query()->create([
            'property_id' => $property->id,
            'mode' => TransportMode::Boat,
            'name' => $name,
            'place' => $name,
            'active' => true,
        ]);
    }
}
