<?php

namespace App\Data\Facilities;

use App\Models\FacilitySession;
use App\Models\RatePlan;
use App\Models\RatePlanPackageLeg;
use Spatie\LaravelData\Data;

/**
 * A day package the Book tour Sheet offers: its name, its facility, the facility's sessions and any third-party stay it
 * includes (TK05's Selingan night). Expects `tourFacility.sessions` and `packageLegs` to be loaded.
 */
class TourOptionData extends Data
{
    /**
     * @param  list<FacilitySessionData>  $sessions
     * @param  list<string>  $stays  The day package's third-party stays: "Selingan Island · 1 night".
     */
    public function __construct(
        public int $id,
        public string $name,
        public int $facilityId,
        public string $facilityName,
        public int $capacity,
        public array $sessions,
        public array $stays = [],
    ) {}

    public static function fromModel(RatePlan $plan): self
    {
        $facility = $plan->tourFacility;

        return new self(
            $plan->id,
            $plan->name,
            $facility->id,
            $facility->name,
            $facility->capacity,
            array_values($facility->sessions->map(fn (FacilitySession $session): FacilitySessionData => FacilitySessionData::fromModel($session))->all()),
            array_values($plan->packageLegs->map(fn (RatePlanPackageLeg $leg): string => trans_choice(':name · :count night|:name · :count nights', $leg->default_nights, ['name' => (string) $leg->third_party_name]))->all()),
        );
    }
}
