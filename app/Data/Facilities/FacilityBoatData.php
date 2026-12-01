<?php

namespace App\Data\Facilities;

use App\Models\FacilityBoat;
use Spatie\LaravelData\Data;

/** A boat on the Facilities settings Boats tab and in the Activities run sheet picker. */
class FacilityBoatData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public ?int $seats,
        public bool $active,
        public int $upcomingSessions = 0,
    ) {}

    /**
     * `upcomingSessions` counts the sessions from the business date on that have the boat, on Settings only. They block Delete.
     */
    public static function fromModel(FacilityBoat $boat, int $upcomingSessions = 0): self
    {
        return new self(id: $boat->id, name: $boat->name, seats: $boat->seats, active: $boat->active, upcomingSessions: $upcomingSessions);
    }
}
