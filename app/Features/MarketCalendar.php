<?php

namespace App\Features;

use App\Models\Property;
use Laravel\Pennant\Attributes\Name;

/**
 * Unlocks Holidays and events: the tab beside the rate calendar, the dates on the rate calendar and the reminders.
 * See docs/08-rates/05-market-calendar.md#feature-flag.
 */
#[Name('market-calendar')]
class MarketCalendar
{
    /**
     * Off until a platform admin turns it on. Properties from before the flag were turned on by migration.
     */
    public function resolve(Property $property): bool
    {
        return false;
    }
}
