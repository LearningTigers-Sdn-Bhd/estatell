<?php

namespace App\Data\Facilities;

use App\Models\FacilityGuide;
use Spatie\LaravelData\Data;

/** A guide on the Facilities settings Guides tab and in the Activities run sheet picker. */
class FacilityGuideData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $phone,
        public bool $active,
        public int $upcomingSessions = 0,
    ) {}

    /**
     * `upcomingSessions` counts the sessions from the business date on that have the guide, on Settings only. They block Delete.
     */
    public static function fromModel(FacilityGuide $guide, int $upcomingSessions = 0): self
    {
        return new self(id: $guide->id, name: $guide->name, phone: $guide->phone, active: $guide->active, upcomingSessions: $upcomingSessions);
    }
}
