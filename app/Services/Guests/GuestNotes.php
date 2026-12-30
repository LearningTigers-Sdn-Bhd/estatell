<?php

namespace App\Services\Guests;

use App\Models\Guest;
use App\Models\GuestNote;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The notes staff see on a guest. It only reads.
 * See docs/11-guests/06-shared-profiles.md#shared-notes.
 */
class GuestNotes
{
    public function __construct(private LinkedGuests $linkedGuests) {}

    /**
     * The guest's own notes and the shared notes of its linked guests, newest first. A shared note is read where it was
     * written and never copied, so it goes when the guests are unlinked, sharing is off or it is deleted there.
     *
     * @return Collection<int, GuestNote>
     */
    public function of(Guest $guest): Collection
    {
        $linkedIds = $this->linkedGuests->of($guest)->modelKeys();

        return GuestNote::query()
            ->where(fn (Builder $query) => $query
                ->where('guest_id', $guest->id)
                ->orWhere(fn (Builder $query) => $query->whereIn('guest_id', $linkedIds)->where('is_shared', true)))
            ->with(['author', 'guest.property'])
            ->latest()
            ->latest('id')
            ->get();
    }
}
