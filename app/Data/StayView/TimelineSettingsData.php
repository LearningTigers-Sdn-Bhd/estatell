<?php

namespace App\Data\StayView;

use App\Enums\OccupancyPosition;
use App\Models\TimelineSetting;
use Spatie\LaravelData\Data;

/**
 * The Timeline choices every staff member of the property shares. A property with no saved row gets the defaults.
 */
class TimelineSettingsData extends Data
{
    public function __construct(
        public OccupancyPosition $occupancyPosition,
        /** Null: the first plan in the property's order. */
        public ?int $defaultRatePlanId,
    ) {}

    public static function fromSetting(?TimelineSetting $setting): self
    {
        return new self(
            occupancyPosition: $setting === null ? OccupancyPosition::Bottom : $setting->occupancy_position,
            defaultRatePlanId: $setting?->default_rate_plan_id,
        );
    }
}
