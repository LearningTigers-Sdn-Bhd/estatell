<?php

namespace App\Jobs;

use App\Actions\BookingEngine\SaveRoadDistance;
use App\Models\NearbyPlace;
use App\Models\Property;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Looks up the road distance from a property to one of its nearby places. While it waits, and when every try fails,
 * pages show the direct distance. Only one job for a property and place waits at a time: it reads the location
 * when it starts, so a second one would ask the same. See docs/29-booking-engine/06-content-registries.md#road-distance.
 */
class SaveRoadDistanceJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Places, so up to 4 requests (drive and walk): below Geoapify's free 5 a second. */
    public const int PER_SECOND = 2;

    public int $tries = 4;

    /** A lock left behind by a lost job ends after an hour. The longest planned wait is 10 minutes. */
    public int $uniqueFor = 3600;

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

    public function uniqueId(): string
    {
        return "{$this->propertyId}:{$this->nearbyPlaceId}";
    }

    /**
     * When the job at this position of a batch may start, so the batch stays under Geoapify's limit per second.
     */
    public static function startTime(int $index): CarbonImmutable
    {
        return now()->addSeconds(intdiv($index, self::PER_SECOND));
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
