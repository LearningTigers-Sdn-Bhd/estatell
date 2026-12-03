<?php

namespace App\Data\UnitOwners;

use App\Models\Property;
use Spatie\LaravelData\Data;

/**
 * One linked property on the owner portal home. See docs/36-unit-owners/04-owner-portal.md#other-data-classes.
 */
class OwnerPropertyData extends Data
{
    public function __construct(
        public string $code,
        public string $name,
        public ?string $logoUrl,
        public int $unitCount,
        public int $nightsBookedThisMonth,
    ) {}

    public static function fromProperty(Property $property, int $unitCount, int $nightsBookedThisMonth): self
    {
        return new self(
            code: $property->code,
            name: $property->name,
            logoUrl: OwnerSwitcherData::logoUrl($property),
            unitCount: $unitCount,
            nightsBookedThisMonth: $nightsBookedThisMonth,
        );
    }
}
