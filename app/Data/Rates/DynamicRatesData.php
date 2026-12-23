<?php

namespace App\Data\Rates;

use App\Models\DynamicRateSetting;
use App\Models\DynamicRateTier;
use Spatie\LaravelData\Data;

/** The dynamic rates of a property, as the settings page edits them. */
class DynamicRatesData extends Data
{
    /**
     * @param  list<DynamicRateTierData>  $tiers  By occupancy, lowest first
     * @param  list<int>  $ratePlanIds
     * @param  list<int>  $roomTypeIds
     */
    public function __construct(
        public bool $enabled,
        public array $tiers,
        public array $ratePlanIds,
        public array $roomTypeIds,
    ) {}

    /**
     * Picks that can no longer be chosen, such as an archived plan, are left out. A property that never saved starts
     * off, with everything picked.
     *
     * @param  list<int>  $planIds  The plans that can be picked
     * @param  list<int>  $roomTypeIds  The room types that can be picked
     */
    public static function fromModel(?DynamicRateSetting $settings, array $planIds, array $roomTypeIds): self
    {
        if ($settings === null) {
            return new self(false, [], $planIds, $roomTypeIds);
        }

        return new self(
            enabled: $settings->enabled,
            tiers: array_values($settings->tiers->map(fn (DynamicRateTier $tier): DynamicRateTierData => DynamicRateTierData::fromModel($tier))->all()),
            ratePlanIds: array_values(array_intersect($planIds, $settings->ratePlans->modelKeys())),
            roomTypeIds: array_values(array_intersect($roomTypeIds, $settings->roomTypes->modelKeys())),
        );
    }
}
