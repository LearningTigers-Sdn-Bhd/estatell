<?php

namespace App\Data\Rates;

use App\Models\RatePlanActivity;
use Spatie\LaravelData\Data;

/**
 * One suggested activity of a package, for the rate plan's Activities tab. `dayOffset` 0 is the arrival day.
 * See docs/09-packages/03-package-activities.md.
 */
class RatePlanActivityData extends Data
{
    public function __construct(
        public int $id,
        public int $facilityId,
        public ?int $facilitySessionId,
        public int $dayOffset,
        public bool $isDefaultSelected,
    ) {}

    public static function fromModel(RatePlanActivity $activity): self
    {
        return new self(
            id: $activity->id,
            facilityId: $activity->facility_id,
            facilitySessionId: $activity->facility_session_id,
            dayOffset: $activity->day_offset,
            isDefaultSelected: $activity->is_default_selected,
        );
    }
}
