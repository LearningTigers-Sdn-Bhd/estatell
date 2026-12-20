<?php

namespace App\Features;

use App\Models\Property;
use Laravel\Pennant\Attributes\Name;

/**
 * Shows the MyKad Reader chip and the guest-row MyKad toggles, which fill guest details from the chip on a MyKad.
 * Only the UI changes: typed IC numbers work the same while it is off.
 */
#[Name('mykad-reader')]
class MykadReader
{
    /**
     * Off until a platform admin turns it on. Properties from before the flag were turned on by migration.
     */
    public function resolve(Property $property): bool
    {
        return false;
    }
}
