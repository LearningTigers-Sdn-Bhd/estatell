<?php

namespace App\Actions\Guests;

use App\Models\Guest;
use App\Models\Property;

class UnlinkPropertyGuests
{
    /**
     * Unlink every guest of a property that leaves its group. The guests keep their details. Returns how many were
     * linked. `RemovePropertyFromGroup` calls this in its own transaction and logs the count.
     * See docs/11-guests/06-shared-profiles.md#merging-archiving-and-leaving-a-group.
     */
    public function __invoke(Property $property): int
    {
        return Guest::query()->toBase()->where('property_id', $property->id)->whereNotNull('shared_key')->update(['shared_key' => null]);
    }
}
