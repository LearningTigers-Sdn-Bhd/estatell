<?php

namespace App\Services\Reservations;

use App\Enums\TransportMode;
use App\Models\UnitAddOn;
use App\Models\UnitTransportLegAddOn;
use App\Services\Transportation\RoadTransport;

/**
 * The name of an add-on on the folio and the Add-ons tab: the charge item name, for a child price row the age group,
 * and for a transport charge the leg it pays for, for example "Breakfast · Child 4–11", "Speedboat Fare · Boat out" or
 * "Airport van · Transfer in", or "KK van · Transfer in, part 2" for a later part. The leg has no date: a posted line keeps its description, and a leg's date moves with the
 * stay. Load `chargeItem`, `ageGroup` and `legLinks.unitTransportLeg` first. See docs/24-transportation/06-legs.md#charge.
 */
class AddOnLabel
{
    public static function for(UnitAddOn $addOn): string
    {
        $parts = [$addOn->chargeItem->name];

        if ($addOn->property_age_group_id !== null && $addOn->ageGroup !== null) {
            $parts[] = $addOn->ageGroup->label.' '.$addOn->ageGroup->min_age.'–'.$addOn->ageGroup->max_age;
        }

        $leg = $addOn->legLinks->first(fn (UnitTransportLegAddOn $link): bool => $link->unitTransportLeg !== null)?->unitTransportLeg;

        if ($leg !== null) {
            $parts[] = $leg->mode === TransportMode::Road ? RoadTransport::partLabel($leg->direction, $leg->part) : $leg->direction->label($leg->mode);
        }

        return implode(' · ', $parts);
    }
}
