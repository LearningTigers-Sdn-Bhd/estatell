<?php

namespace App\Actions\BookingEngine;

use App\Models\NearbyPlace;
use App\Models\Property;
use App\Services\BookingEngine\NearbyPlaceSuggestions;
use App\Services\BookingEngine\RoadDistance;
use App\Services\BookingEngine\RoadDistanceUnavailable;
use Illuminate\Support\Facades\DB;

class SaveRoadDistance
{
    /** Farther than this in a straight line, nobody walks, so the walk is not looked up. */
    private const float WALK_LOOKUP_KM = 2.0;

    public function __construct(private readonly RoadDistance $roadDistance, private readonly NearbyPlaceSuggestions $nearbyPlaces) {}

    /**
     * Look up the road distance from the property to one of its places, and the walking time when it is close, and save
     * them. Returns false, and saves nothing, when there is no API key, the property has no location or no longer has the
     * place, or the property moved while Geoapify was answering.
     * When only the walk gets no answer, the road distance is saved before the exception goes on, so a retry can add the walk.
     *
     * @throws RoadDistanceUnavailable
     */
    public function __invoke(Property $property, NearbyPlace $place): bool
    {
        $latitude = $property->latitude;
        $longitude = $property->longitude;

        if (! $this->roadDistance->isConfigured() || $latitude === null || $longitude === null) {
            return false;
        }

        $ownPlace = $this->nearbyPlaces->ownPlaces($property)->firstWhere('id', $place->id);

        if ($ownPlace === null) {
            return false;
        }

        $km = $this->roadDistance->between($latitude, $longitude, $place->latitude, $place->longitude);

        if ((float) $ownPlace->getAttribute('distance_km') > self::WALK_LOOKUP_KM) {
            return $this->save($property, $place, ['road_distance_km' => $km, 'walk_minutes' => null]);
        }

        try {
            $walkMinutes = $this->roadDistance->walkMinutes($latitude, $longitude, $place->latitude, $place->longitude);
        } catch (RoadDistanceUnavailable $exception) {
            $this->save($property, $place, ['road_distance_km' => $km]);

            throw $exception;
        }

        return $this->save($property, $place, ['road_distance_km' => $km, 'walk_minutes' => $walkMinutes]);
    }

    /**
     * Save what was measured from the location `$property` was loaded with, unless the property has moved since.
     *
     * @param  array{road_distance_km: float|null, walk_minutes?: int|null}  $measured
     */
    private function save(Property $property, NearbyPlace $place, array $measured): bool
    {
        return DB::transaction(function () use ($property, $place, $measured): bool {
            $current = Property::query()->lockForUpdate()->find($property->id);

            if ($current === null || $current->latitude !== $property->latitude || $current->longitude !== $property->longitude) {
                return false;
            }

            return $current->nearbyPlaces()->updateExistingPivot($place->id, $measured) === 1;
        });
    }
}
