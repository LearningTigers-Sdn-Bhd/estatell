<?php

namespace App\Actions\Guests;

use App\Models\Guest;
use App\Models\User;
use App\Services\Guests\LinkedGuests;

class SyncLinkedVip
{
    public function __construct(private LinkedGuests $linkedGuests) {}

    /**
     * Give the linked guests at the other properties the same VIP mark as the guest, on or off. Each guest that changes
     * gets its own activity entry.
     *
     * The Action that made the change calls this in its own transaction, after it locked the guests with `LinkedGuests`.
     * See docs/11-guests/06-shared-profiles.md#vip.
     */
    public function __invoke(?User $actor, Guest $guest): void
    {
        foreach ($this->linkedGuests->of($guest) as $linked) {
            if ($linked->is_vip === $guest->is_vip) {
                continue;
            }

            $linked->is_vip = $guest->is_vip;
            $linked->save();

            activity()
                ->performedOn($linked)
                ->causedBy($actor)
                ->event($guest->is_vip ? 'guest.vip_set' : 'guest.vip_removed')
                ->withProperties(['property_id' => $linked->property_id, 'from_property_id' => $guest->property_id])
                ->log($guest->is_vip ? 'Guest marked VIP' : 'Guest VIP mark removed');
        }
    }
}
