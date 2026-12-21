<?php

namespace App\Actions\BookingEngine;

use App\Jobs\SaveRoadDistanceJob;
use App\Models\Property;
use Illuminate\Support\Facades\DB;

class RefreshRoadDistances
{
    /**
     * The property moved: clear the road distances and walking times measured from the old location and look each one up again. With no
     * location left, they are only cleared. The jobs are queued after the commit: a job that already waits for a place
     * then reads the new location, so the place needs no second one.
     */
    public function __invoke(Property $property): void
    {
        DB::transaction(function () use ($property): void {
            $property->nearbyPlaces()->newPivotQuery()->update(['road_distance_km' => null, 'walk_minutes' => null]);

            if ($property->latitude === null || $property->longitude === null) {
                return;
            }

            $placeIds = $property->nearbyPlaces()->pluck('nearby_places.id')->values();

            DB::afterCommit(function () use ($property, $placeIds): void {
                foreach ($placeIds as $index => $placeId) {
                    SaveRoadDistanceJob::dispatch($property->id, $placeId)->delay(SaveRoadDistanceJob::startTime($index));
                }
            });
        });
    }
}
