<?php

namespace App\Services\Guests;

use App\Data\Guests\GuestBlacklistData;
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
     * The relations `alsoUpdates()` reads. Load them with a list of guests, so each guest needs no query of its own.
     */
    public const array RELATIONS = ['property.group', 'linkedGuests.property'];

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
     * Whether two guests of properties that share guests can be put in one link: both are open, and the link would not
     * hold two guests of one property. Merged guests that still have a link count, as in the unique index. Load
     * `RELATIONS` first for a list.
     */
    public function canLink(Guest $guest, Guest $other): bool
    {
        foreach ([$guest, $other] as $one) {
            if ($one->merged_into_id !== null || $one->anonymized_at !== null) {
                return false;
            }
        }

        return $this->areShared($guest->property, $other->property)
            && array_intersect($this->propertyIds($guest), $this->propertyIds($other)) === [];
    }

    /**
     * The properties of the guest's link, or its own property when it is not linked.
     *
     * @return list<int>
     */
    private function propertyIds(Guest $guest): array
    {
        return $guest->shared_key === null ? [$guest->property_id] : array_values($guest->linkedGuests->pluck('property_id')->all());
    }

    /**
     * The guest, locked for an edit. Its linked guests are locked with it, in id order, so two edits of the same person
     * at once cannot block each other.
     */
    public function lock(int $guestId): Guest
    {
        return $this->lockMany([$guestId])->findOrFail($guestId);
    }

    /**
     * The guests, locked for one change together with all of their linked guests, in id order.
     *
     * @param  list<int>  $guestIds
     * @return Collection<int, Guest>
     */
    public function lockMany(array $guestIds): Collection
    {
        $keys = Guest::query()->whereKey($guestIds)->whereNotNull('shared_key')->pluck('shared_key')->all();

        return Guest::query()
            ->where(fn (Builder $query) => $query->whereKey($guestIds)->orWhereIn('shared_key', $keys))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->whereIn('id', $guestIds);
    }

    /**
     * The names of the other properties that have the guest, for a notice to staff. Named with sharing off too, because
     * the guests are still there. Load `linkedGuests.property` first for a list.
     *
     * @return list<string>
     */
    public function propertyNames(Guest $guest): array
    {
        if ($guest->shared_key === null) {
            return [];
        }

        return array_values($guest->loadMissing('linkedGuests.property')->linkedGuests
            ->reject(fn (Guest $linked): bool => $linked->id === $guest->id || $linked->merged_into_id !== null || $linked->anonymized_at !== null)
            ->map(fn (Guest $linked): string => $linked->property->name)
            ->sort()
            ->all());
    }

    /**
     * The names of the other properties where an edit of the guest is copied to: those of the guests in `of()`. Load
     * `RELATIONS` first for a list.
     *
     * @return list<string>
     */
    public function alsoUpdates(Guest $guest): array
    {
        if ($guest->shared_key === null) {
            return [];
        }

        $property = $guest->loadMissing(self::RELATIONS)->property;

        return array_values($guest->linkedGuests
            ->filter(fn (Guest $linked): bool => $linked->id !== $guest->id
                && $linked->merged_into_id === null
                && $linked->anonymized_at === null
                && $this->areShared($property, $linked->property))
            ->map(fn (Guest $linked): string => $linked->property->name)
            ->sort()
            ->all());
    }

    /**
     * The other properties that blacklisted the person, with their reasons, seen from `$viewing`. Only properties that
     * share guests with `$viewing` are named. Load `RELATIONS` first for a list.
     *
     * @return list<GuestBlacklistData>
     */
    public function blacklistedAt(Guest $guest, Property $viewing): array
    {
        $guests = $guest->loadMissing(self::RELATIONS)->shared_key === null ? new Collection([$guest]) : $guest->linkedGuests;

        return array_values($guests
            ->filter(fn (Guest $linked): bool => $linked->blacklisted_at !== null
                && $linked->property_id !== $viewing->id
                && $linked->merged_into_id === null
                && $linked->anonymized_at === null
                && $this->areShared($viewing, $linked->property))
            ->sortBy(fn (Guest $linked): string => $linked->property->name)
            ->map(fn (Guest $linked): GuestBlacklistData => new GuestBlacklistData($linked->property->name, $linked->blacklist_reason))
            ->all());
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
