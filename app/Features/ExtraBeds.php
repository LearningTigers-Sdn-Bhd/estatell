<?php

namespace App\Features;

use App\Models\Property;
use Laravel\Pennant\Attributes\Name;

/**
 * Unlocks Extra beds: the stock of extra beds and mattresses, and assigning them to rooms.
 * See docs/39-extra-beds/01-overview.md#feature-flag.
 */
#[Name('extra-beds')]
class ExtraBeds
{
    /**
     * Off for every property until a platform admin turns it on.
     */
    public function resolve(Property $property): bool
    {
        return false;
    }
}
