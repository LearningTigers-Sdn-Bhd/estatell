<?php

namespace App\Features;

use App\Models\Property;
use Laravel\Pennant\Attributes\Name;

/**
 * Unlocks unit owners (people who own the units a property runs as one hotel), their ownership dates and the owner
 * portal. See docs/36-unit-owners/01-overview.md#feature-flag.
 */
#[Name('unit-owners')]
class UnitOwners
{
    /**
     * Off until a platform admin turns it on.
     */
    public function resolve(Property $property): bool
    {
        return false;
    }
}
