<?php

namespace App\Actions\Guests;

use App\Models\Guest;
use App\Models\User;

class JoinGuestLinks
{
    /**
     * Give the link of a merged guest to the guest that is kept. When both are linked, the guests of the merged guest's
     * link join the kept guest's link. A property has one guest per link, so where the kept guest already has a linked
     * guest, the other guest there does not join: it keeps its details and gets no more edits. It then stays on the merged
     * guest's link, so its next trip finds the kept guest (`BringGuestToProperty`) and not a new copy. Links change with
     * sharing off too, because they are kept while it is off.
     *
     * `MergeGuests` calls this in its own transaction, after it locked the guests with `LinkedGuests::lockMany()`.
     * See docs/11-guests/06-shared-profiles.md#merging-archiving-and-leaving-a-group.
     */
    public function __invoke(?User $actor, Guest $survivor, Guest $merged): void
    {
        $key = $merged->shared_key;

        if ($key === null) {
            return;
        }

        if ($survivor->shared_key === null) {
            $merged->forceFill(['shared_key' => null])->save();
            $survivor->forceFill(['shared_key' => $key])->save();

            return;
        }

        $linked = Guest::query()->where('shared_key', $survivor->shared_key)->get();
        $linkedIds = $linked->modelKeys();
        $holders = $linked->keyBy('property_id');

        $allJoined = true;

        foreach (Guest::query()->where('shared_key', $key)->whereKeyNot($merged->id)->orderBy('id')->get() as $guest) {
            $holder = $holders->get($guest->property_id);

            // A guest merged into this one before still holds the place of its property in the kept guest's link.
            if ($holder !== null && $holder->merged_into_id === $guest->id) {
                $holder->forceFill(['shared_key' => null])->save();
                $holder = null;
            }

            if ($holder === null) {
                $guest->forceFill(['shared_key' => $survivor->shared_key])->save();

                continue;
            }

            // A guest merged there before leads to its kept guest, which is already in this link.
            if ($guest->merged_into_id !== null && in_array($guest->merged_into_id, $linkedIds, true)) {
                $guest->forceFill(['shared_key' => null])->save();

                continue;
            }

            $allJoined = false;

            activity()
                ->performedOn($guest)
                ->causedBy($actor)
                ->event('guest.unlinked')
                ->withProperties(['property_id' => $guest->property_id, 'from_property_id' => $survivor->property_id])
                ->log('Guest unlinked');
        }

        if ($allJoined) {
            $merged->forceFill(['shared_key' => null])->save();
        }
    }
}
