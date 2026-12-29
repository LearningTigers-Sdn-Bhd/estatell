<?php

namespace App\Actions\Guests;

use App\Enums\PermissionEnum;
use App\Models\Guest;
use App\Models\Property;
use App\Models\User;
use App\Services\Guests\GroupGuests;

class PickGroupGuest
{
    public function __construct(private GroupGuests $groupGuests, private BringGuestToProperty $bringGuestToProperty) {}

    /**
     * The guest to use at `$property` when staff picked a guest of another property of the group: the one linked there,
     * or a new linked copy. Null, with nothing written, when the guest is not one of a property that shares guests with
     * this one, or the actor may not add guests here. The caller runs it inside its own transaction.
     * See docs/11-guests/06-shared-profiles.md#finding-a-guest-of-another-property.
     */
    public function __invoke(?User $actor, Property $property, int $guestId): ?Guest
    {
        if ($actor === null || ! $actor->can(PermissionEnum::GuestsManage->value)) {
            return null;
        }

        $guest = $this->groupGuests->find($property, $guestId);

        return $guest === null ? null : ($this->bringGuestToProperty)($actor, $guest, $property);
    }
}
