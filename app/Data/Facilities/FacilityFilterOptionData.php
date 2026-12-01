<?php

namespace App\Data\Facilities;

use App\Enums\FacilityKind;
use App\Models\Facility;
use App\Models\FacilitySession;
use Spatie\LaravelData\Data;

/**
 * An activity or facility in a filter's picker (the Activity Calendar and the Facility bookings report): its name, its
 * kind, whether it is available, and its sessions (start and end), empty when it takes any time.
 * See docs/33-facilities/07-activities.md#activity-filter.
 */
class FacilityFilterOptionData extends Data
{
    /**
     * @param  list<FacilitySessionData>  $sessions
     */
    public function __construct(
        public int $id,
        public string $name,
        public FacilityKind $kind,
        public string $kindLabel,
        public bool $available,
        public array $sessions,
    ) {}

    /**
     * Load the ordered `sessions` first.
     */
    public static function fromModel(Facility $facility): self
    {
        return new self(
            id: $facility->id,
            name: $facility->name,
            kind: $facility->kind,
            kindLabel: $facility->kind->label(),
            available: $facility->active,
            sessions: array_values($facility->sessions->map(fn (FacilitySession $session): FacilitySessionData => FacilitySessionData::fromModel($session))->all()),
        );
    }
}
