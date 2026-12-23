<?php

namespace App\Features;

use App\Models\Property;
use Laravel\Pennant\Attributes\Name;

/**
 * Unlocks Dynamic rates: the tab beside the rate calendar, and the prices that follow the occupancy.
 * See docs/08-rates/06-dynamic-rates.md#feature-flag.
 */
#[Name('dynamic-rates')]
class DynamicRates
{
    /**
     * Off for every property until a platform admin turns it on.
     */
    public function resolve(Property $property): bool
    {
        return false;
    }
}
