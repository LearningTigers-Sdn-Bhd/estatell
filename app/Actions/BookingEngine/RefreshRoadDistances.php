<?php

namespace App\Actions\BookingEngine;

use App\Jobs\SaveRoadDistanceJob;
use App\Models\Property;
use Illuminate\Support\Facades\DB;

class RefreshRoadDistances
{
    /**
     * The property moved: clear the road distances and walking times measured from the old location and look each one up again. With no
     * location left, they are only cleared.
     */
    public function __invoke(Property $property): void
    {
        DB::transaction(function () use ($property): void {
            $property->nearbyPlaces()->newPivotQuery()->update(['road_distance_km' => null, 'walk_minutes' => null]);

            if ($property->latitude === null || $property->longitude === null) {
                return;
            }

            foreach ($property->nearbyPlaces()->pluck('nearby_places.id') as $placeId) {
                SaveRoadDistanceJob::dispatch($property->id, $placeId);
            }
        });
    }
}
