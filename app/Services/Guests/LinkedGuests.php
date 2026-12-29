<?php

namespace App\Services\Guests;

use App\Models\Guest;
use App\Models\Property;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The same person's guests at the other properties of a group that shares guest profiles.
 * See docs/11-guests/06-shared-profiles.md.
 */
class LinkedGuests
{
    /**
     * Whether two properties are in one group with sharing on.
     */
    public function areShared(Property $from, Property $to): bool
    {
        return $from->property_group_id !== null
            && $from->property_group_id === $to->property_group_id
            && $from->group->share_guest_profiles;
    }

    /**
     * The guest, locked for an edit. Its linked guests are locked with it, in id order, so two edits of the same person
     * at once cannot block each other.
     */
    public function lock(int $guestId): Guest
    {
        $key = Guest::query()->whereKey($guestId)->value('shared_key');

        if ($key !== null) {
            Guest::query()->where('shared_key', $key)->orderBy('id')->lockForUpdate()->get(['id']);
        }

        return Guest::query()->lockForUpdate()->findOrFail($guestId);
    }

    /**
     * The guests that get a copy of an edit of `$guest`. Merged and anonymized guests are left out. Empty when the guest
     * is not linked or its group does not share.
     *
     * @return Collection<int, Guest>
     */
    public function of(Guest $guest): Collection
    {
        if ($guest->shared_key === null) {
            return new Collection;
        }

        $property = $guest->loadMissing('property.group')->property;

        if ($property->property_group_id === null || ! $property->group->share_guest_profiles) {
            return new Collection;
        }

        return Guest::query()
            ->where('shared_key', $guest->shared_key)
            ->whereKeyNot($guest->id)
            ->whereHas('property', fn (Builder $query) => $query->where('property_group_id', $property->property_group_id))
            ->notMerged()
            ->whereNull('anonymized_at')
            ->orderBy('id')
            ->get();
    }
}
