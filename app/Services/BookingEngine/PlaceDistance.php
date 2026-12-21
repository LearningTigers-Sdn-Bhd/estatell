<?php

namespace App\Services\BookingEngine;

use App\Models\NearbyPlace;

/**
 * How far a nearby place is from the property: by road once Geoapify has measured it, and the direct line until then.
 * See docs/29-booking-engine/06-content-registries.md#road-distance.
 */
readonly class PlaceDistance
{
    private function __construct(public float $km, public bool $byRoad) {}

    /**
     * Null when the property has no location. The place needs the `distance_km` attribute from `NearbyPlaceSuggestions`.
     */
    public static function of(NearbyPlace $place): ?self
    {
        $road = $place->pivot?->road_distance_km;

        if ($road !== null) {
            return new self((float) $road, true);
        }

        $direct = $place->getAttribute('distance_km');

        return $direct === null ? null : new self((float) $direct, false);
    }

    /**
     * "About 5.8 km by road" or "2.5 km in a straight line". A place next door reads 0.1 km, never 0.0 km.
     */
    public function label(): string
    {
        $km = number_format(max($this->km, 0.1), 1);

        return $this->byRoad ? __('About :km km by road', ['km' => $km]) : __(':km km in a straight line', ['km' => $km]);
    }
}
