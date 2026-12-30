<?php

namespace App\Actions\Guests;

use App\Models\Guest;
use App\Models\GuestNote;
use App\Models\User;
use App\Services\Guests\LinkedGuests;

class AddGuestNote
{
    public function __construct(private LinkedGuests $linkedGuests) {}

    /**
     * Add an internal note to the guest. Notes cannot be edited or deleted. A shared note also shows on the linked
     * guests at the other properties. It is shared only while there is a linked guest to share it with.
     * Returns null when the guest was merged into another guest or anonymized.
     */
    public function __invoke(User $actor, Guest $guest, string $body, bool $share = false): ?GuestNote
    {
        if ($guest->merged_into_id !== null || $guest->anonymized_at !== null) {
            return null;
        }

        $note = new GuestNote(['body' => $body]);
        $note->guest_id = $guest->id;
        $note->author_id = $actor->id;
        $note->is_shared = $share && $this->linkedGuests->of($guest)->isNotEmpty();
        $note->save();

        return $note;
    }
}
