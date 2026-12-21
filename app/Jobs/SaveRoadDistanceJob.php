<?php

namespace App\Jobs;

use App\Actions\BookingEngine\SaveRoadDistance;
use App\Models\NearbyPlace;
use App\Models\Property;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Looks up the road distance from a property to one of its nearby places. While it waits, and when every try fails,
 * pages show the direct distance. See docs/29-booking-engine/06-content-registries.md#road-distance.
 */
class SaveRoadDistanceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 4;

    /**
     * @var list<int>
     */
    public array $backoff = [30, 300, 3600];

    /**
     * Waits for the caller's transaction, so the job never reads a place or a location that is rolled back.
     */
    public function __construct(public readonly int $propertyId, public readonly int $nearbyPlaceId)
    {
        $this->afterCommit();
    }

    public function handle(SaveRoadDistance $save): void
    {
        $property = Property::query()->find($this->propertyId);
        $place = NearbyPlace::query()->find($this->nearbyPlaceId);

        if ($property !== null && $place !== null) {
            $save($property, $place);
        }
    }
}
