<?php

namespace App\Actions\UnitOwners;

use App\Enums\UnitOwnerLinkStatus;
use App\Models\User;

class AcceptUnitOwnerLink
{
    public function __invoke(User $user, int $linkId): bool
    {
        if (! $user->is_unit_owner || $user->deactivated_at !== null) {
            return false;
        }

        return $user->unitOwnerLinks()
            ->whereKey($linkId)
            ->where('status', UnitOwnerLinkStatus::Pending->value)
            ->update([
                'status' => UnitOwnerLinkStatus::Active->value,
                'accepted_at' => now(),
            ]) === 1;
    }
}
