<?php

namespace App\Data\Rates;

use App\Data\Facilities\FacilitySessionData;
use App\Models\Facility;
use App\Models\FacilitySession;
use Spatie\LaravelData\Data;

/**
 * A facility the Activities tab can pick, with its fixed sessions. Expects the `sessions` relation.
 */
class RatePlanActivityFacilityData extends Data
{
    /**
     * @param  list<FacilitySessionData>  $sessions
     */
    public function __construct(
        public int $id,
        public string $name,
        public bool $active,
        public array $sessions,
    ) {}

    public static function fromModel(Facility $facility): self
    {
        return new self(
            id: $facility->id,
            name: $facility->name,
            active: $facility->active,
            sessions: array_values($facility->sessions->sortBy('starts_at')->map(fn (FacilitySession $session): FacilitySessionData => FacilitySessionData::fromModel($session))->all()),
        );
    }
}
