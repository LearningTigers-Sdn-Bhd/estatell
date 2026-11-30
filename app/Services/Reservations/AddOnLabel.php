<?php

namespace App\Services\Reservations;

use App\Enums\TransportMode;
use App\Models\UnitAddOn;
use App\Models\UnitTransportLegAddOn;

/**
 * The name of an add-on on the folio and the Add-ons tab: the charge item name, for a child price row the age group,
 * and for a boat fare the direction of its trip, for example "Breakfast · Child 4–11" or "Speedboat Fare · Boat out".
 * The direction has no date: a posted line keeps its description, and a trip's date moves with the stay. Load
 * `chargeItem`, `ageGroup` and `legLinks.unitTransportLeg` first. See docs/24-transportation/02-boat-trips.md#fare.
 */
class AddOnLabel
{
    public static function for(UnitAddOn $addOn): string
    {
        $parts = [$addOn->chargeItem->name];

        if ($addOn->property_age_group_id !== null && $addOn->ageGroup !== null) {
            $parts[] = $addOn->ageGroup->label.' '.$addOn->ageGroup->min_age.'–'.$addOn->ageGroup->max_age;
        }

        $trip = $addOn->legLinks->first(fn (UnitTransportLegAddOn $link): bool => $link->unitTransportLeg !== null)?->unitTransportLeg;

        if ($trip !== null) {
            $parts[] = $trip->direction->label(TransportMode::Boat);
        }

        return implode(' · ', $parts);
    }
}
