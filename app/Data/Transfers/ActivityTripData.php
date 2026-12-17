<?php

namespace App\Data\Transfers;

use App\Data\Facilities\ActivityVanBookingData;
use Spatie\LaravelData\Data;

/**
 * One activity trip on the Transfers page: a booked session of an activity that needs a van. `key` is the session key
 * (`{facility id}.{Y-m-d}.{H:i}-{H:i}`). `leavesAt` is the van's time, the session start until staff change it; `minutes`
 * runs from it to the session end, so the van is busy for the whole activity. `runId`, `vehicleId`, `driverId` and
 * `guideId` come from its van run (null with no van yet); `activityGuide` is the activity's own guide.
 * See docs/24-transportation/12-activity-trips.md.
 */
class ActivityTripData extends Data
{
    /**
     * @param  list<ActivityVanBookingData>  $bookings
     */
    public function __construct(
        public string $key,
        public int $facilityId,
        public string $activity,
        public string $date,
        public string $startsAt,
        public string $endsAt,
        public string $leavesAt,
        public ?int $minutes,
        public ?int $runId,
        public ?int $vehicleId,
        public ?int $driverId,
        public ?int $guideId,
        public ?string $activityGuide,
        public int $pax,
        public array $bookings,
    ) {}
}
