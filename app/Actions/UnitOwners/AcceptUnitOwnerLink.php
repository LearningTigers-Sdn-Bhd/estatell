<?php

namespace App\Actions\UnitOwners;

use App\Enums\PropertyStatus;
use App\Enums\UnitOwnerLinkStatus;
use App\Features\UnitOwners;
use App\Models\User;
use Laravel\Pennant\Feature;

class AcceptUnitOwnerLink
{
    /**
     * Returns false unless the link is a Pending invitation of this user to a Live property that has the feature on and
     * an unarchived unit owner of the same property.
     */
    public function __invoke(User $user, int $linkId): bool
    {
        if (! $user->is_unit_owner || $user->deactivated_at !== null) {
            return false;
        }

        $link = $user->unitOwnerLinks()
            ->whereKey($linkId)
            ->where('status', UnitOwnerLinkStatus::Pending->value)
            ->whereHas('property', fn ($query) => $query->where('status', PropertyStatus::Live->value))
            ->whereHas('unitOwner', fn ($query) => $query->whereNull('archived_at')->whereColumn('unit_owners.property_id', 'unit_owner_users.property_id'))
            ->with('property')
            ->first();

        if ($link === null || ! Feature::for($link->property)->active(UnitOwners::class)) {
            return false;
        }

        return $user->unitOwnerLinks()
            ->whereKey($link->id)
            ->where('status', UnitOwnerLinkStatus::Pending->value)
            ->update([
                'status' => UnitOwnerLinkStatus::Active->value,
                'accepted_at' => now(),
            ]) === 1;
    }
}
