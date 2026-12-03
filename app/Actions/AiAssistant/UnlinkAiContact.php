<?php

namespace App\Actions\AiAssistant;

use App\Models\AiContact;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Staff remove a chat contact's link to its guest. The chats stay. Returns false without writing or logging when the
 * contact is not linked. See docs/35-ai-assistant/06-contacts.md#linking.
 */
class UnlinkAiContact
{
    public function __invoke(User $actor, AiContact $contact): bool
    {
        return DB::transaction(function () use ($actor, $contact): bool {
            $locked = AiContact::query()->where('property_id', $contact->property_id)->lockForUpdate()->findOrFail($contact->id);
            $guestId = $locked->guest_id;

            if ($guestId === null) {
                return false;
            }

            $locked->update(['guest_id' => null]);

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('ai-assistant.contact-unlinked')
                ->withProperties(['property_id' => $locked->property_id, 'guest_id' => $guestId])
                ->log('AI chat contact unlinked from guest');

            return true;
        });
    }
}
