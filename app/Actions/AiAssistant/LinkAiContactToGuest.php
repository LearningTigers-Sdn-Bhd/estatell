<?php

namespace App\Actions\AiAssistant;

use App\Models\AiContact;
use App\Models\User;
use App\Services\Guests\GuestDirectory;
use Illuminate\Support\Facades\DB;

/**
 * Staff link a chat contact to a guest of the same property. A phone never proves who a guest is, so nothing calls this
 * by itself. The guest is locked first, like `MergeGuests` does, so a merge at the same moment cannot leave the link on
 * the merged guest. Returns false without writing or logging when the contact is already linked, or the guest is
 * merged, archived or another property's. See docs/35-ai-assistant/06-contacts.md#linking.
 */
class LinkAiContactToGuest
{
    public function __construct(private readonly GuestDirectory $guests) {}

    public function __invoke(User $actor, AiContact $contact, int $guestId): bool
    {
        return DB::transaction(function () use ($actor, $contact, $guestId): bool {
            $property = $contact->property()->firstOrFail();
            $guest = $this->guests->findActive($property, $guestId, lock: true);
            $locked = AiContact::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail($contact->id);

            if ($guest === null || $locked->guest_id !== null) {
                return false;
            }

            $locked->update(['guest_id' => $guest->id]);

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('ai-assistant.contact-linked')
                ->withProperties(['property_id' => $property->id, 'guest_id' => $guest->id])
                ->log('AI chat contact linked to guest');

            return true;
        });
    }
}
