<?php

namespace App\Data\Facilities;

use Spatie\LaravelData\Data;

/**
 * A booked session of an activity that needs a van: the activity, its date and times (`Y-m-d`, `H:i`), the activity's
 * own guide when one is picked, and its Tentative and Confirmed bookings. `key` is the session key of the Activity
 * Calendar (`{facility id}.{Y-m-d}.{H:i}-{H:i}`). See docs/24-transportation/12-activity-trips.md.
 */
class ActivityVanSessionData extends Data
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
        public ?string $activityGuide,
        public array $bookings,
    ) {}

    /**
     * The session key `{facility id}.{Y-m-d}.{H:i}-{H:i}`, as the Activity Calendar and the activity trips name a session.
     */
    public static function keyOf(int $facilityId, string $date, string $startsAt, string $endsAt): string
    {
        return "{$facilityId}.{$date}.{$startsAt}-{$endsAt}";
    }
}
