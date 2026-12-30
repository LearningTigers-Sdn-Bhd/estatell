<?php

namespace App\Actions\Guests;

use App\Models\Guest;
use App\Models\User;
use App\Services\Guests\LinkedGuests;
use Illuminate\Support\Facades\DB;

class UnlinkGuest
{
    public function __construct(private LinkedGuests $linkedGuests) {}

    /**
     * Take one guest out of its link. Every guest keeps its details; values that the link replaced do not come back. The
     * guests at the other properties stay linked with each other. Works with sharing off too. Returns false when the
     * guest is not linked.
     * See docs/11-guests/06-shared-profiles.md#linking-guests-who-already-exist.
     */
    public function __invoke(?User $actor, Guest $guest): bool
    {
        return DB::transaction(function () use ($actor, $guest): bool {
            $guest = $this->linkedGuests->lock($guest->id);

            if ($guest->shared_key === null) {
                return false;
            }

            $guest->forceFill(['shared_key' => null])->save();

            activity()
                ->performedOn($guest)
                ->causedBy($actor)
                ->event('guest.unlinked')
                ->withProperties(['property_id' => $guest->property_id])
                ->log('Guest unlinked');

            return true;
        });
    }
}
