<?php

namespace App\Services\Guests;

use App\Models\Guest;
use App\Models\Property;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Guests of the other properties of a group that shares guest profiles, for picking one in a form. Finds nothing for a
 * property in no group, or with sharing off. The caller checks `guests.manage`, because a picked guest is added here.
 * See docs/11-guests/06-shared-profiles.md#finding-a-guest-of-another-property.
 */
class GroupGuests
{
    /** A person can be at several properties, so more rows are read than are shown. */
    private const int ROWS_PER_GUEST = 5;

    /**
     * The first guests of the other properties whose name, email or phone contains the text. A person who already has a
     * guest at this property is left out, and a person at several other properties is listed once.
     *
     * @return Collection<int, Guest>
     */
    public function lookup(Property $property, string $text, int $limit = GuestDirectory::LOOKUP_LIMIT): Collection
    {
        if (mb_strlen(trim($text)) < GuestDirectory::LOOKUP_MIN_LENGTH || ! $this->shares($property)) {
            return new Collection;
        }

        return $this->query($property)
            ->matchingText($text)
            ->whereDoesntHave('linkedGuests', fn (Builder $query) => $query
                ->where('property_id', $property->id)
                ->whereNull('anonymized_at')
                // A merged guest counts only while the guest that was kept is not archived (`BringGuestToProperty`).
                ->where(fn (Builder $query) => $query->whereNull('merged_into_id')->orWhereNotIn(
                    'merged_into_id',
                    Guest::query()->select('id')->where('property_id', $property->id)->whereNotNull('anonymized_at'),
                )))
            ->orderBy('guests.full_name')
            ->orderBy('guests.id')
            ->limit($limit * self::ROWS_PER_GUEST)
            ->with(LinkedGuests::RELATIONS)
            ->get()
            ->unique(fn (Guest $guest): string => $guest->shared_key ?? (string) $guest->id)
            ->take($limit)
            ->values();
    }

    /**
     * The guest, when it is an open guest of another property that shares guests with this one.
     */
    public function find(Property $property, int $guestId): ?Guest
    {
        return $this->shares($property) ? $this->query($property)->find($guestId) : null;
    }

    public function shares(Property $property): bool
    {
        return $property->property_group_id !== null && $property->group->share_guest_profiles;
    }

    /**
     * The open guests of the other properties of the group. Check `shares()` first.
     *
     * @return Builder<Guest>
     */
    public function query(Property $property): Builder
    {
        return Guest::query()
            ->whereHas('property', fn (Builder $query) => $query
                ->where('property_group_id', $property->property_group_id)
                ->whereKeyNot($property->id))
            ->notMerged()
            ->whereNull('guests.anonymized_at');
    }
}
