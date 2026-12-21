<?php

namespace App\Actions\BookingEngine;

use App\Models\NearbyPlace;
use App\Models\Property;
use App\Services\BookingEngine\RoadDistance;
use App\Services\BookingEngine\RoadDistanceUnavailable;
use Illuminate\Support\Facades\DB;

class SaveRoadDistance
{
    public function __construct(private readonly RoadDistance $roadDistance) {}

    /**
     * Look up the road distance from the property to one of its places and save it. Returns false, and saves nothing,
     * when there is no API key, the property has no location or no longer has the place, or the property moved while
     * Geoapify was answering.
     *
     * @throws RoadDistanceUnavailable
     */
    public function __invoke(Property $property, NearbyPlace $place): bool
    {
        $latitude = $property->latitude;
        $longitude = $property->longitude;

        if (! $this->roadDistance->isConfigured() || $latitude === null || $longitude === null || ! $property->nearbyPlaces()->whereKey($place->id)->exists()) {
            return false;
        }

        $km = $this->roadDistance->between($latitude, $longitude, $place->latitude, $place->longitude);

        return DB::transaction(function () use ($property, $place, $latitude, $longitude, $km): bool {
            $current = Property::query()->lockForUpdate()->find($property->id);

            if ($current === null || $current->latitude !== $latitude || $current->longitude !== $longitude) {
                return false;
            }

            return $current->nearbyPlaces()->updateExistingPivot($place->id, ['road_distance_km' => $km]) === 1;
        });
    }
}
