<?php

namespace App\Data\Reservations;

use App\Data\Facilities\FacilitySessionData;
use App\Enums\FacilityBookedBy;
use App\Models\FacilitySession;
use App\Models\RatePlanActivity;
use Spatie\LaravelData\Data;

/**
 * One activity a package suggests, for the booking form's Activities rows. `dayOffset` 0 is the arrival day.
 * `sessionId` is the suggested session, or null to pick one. `perPerson` books one place per guest, otherwise one item.
 * Expects the `facility.sessions` relation. See docs/09-packages/03-package-activities.md#booking-form.
 */
class PackageActivityOptionData extends Data
{
    /**
     * @param  list<FacilitySessionData>  $sessions
     */
    public function __construct(
        public int $id,
        public int $ratePlanId,
        public int $facilityId,
        public string $facilityName,
        public int $dayOffset,
        public bool $isDefaultSelected,
        public ?int $sessionId,
        public bool $perPerson,
        public array $sessions,
    ) {}

    public static function fromModel(RatePlanActivity $activity): self
    {
        $facility = $activity->facility;

        return new self(
            id: $activity->id,
            ratePlanId: $activity->rate_plan_id,
            facilityId: $facility->id,
            facilityName: $facility->name,
            dayOffset: $activity->day_offset,
            isDefaultSelected: $activity->is_default_selected,
            sessionId: $activity->facility_session_id,
            perPerson: $facility->booked_by === FacilityBookedBy::Person,
            sessions: array_values($facility->sessions->sortBy('starts_at')->map(fn (FacilitySession $session): FacilitySessionData => FacilitySessionData::fromModel($session))->all()),
        );
    }
}
