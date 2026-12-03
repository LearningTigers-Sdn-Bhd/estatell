<?php

namespace App\Actions\AiAssistant;

use App\Models\AiContact;
use App\Models\Guest;

/**
 * Point a merged guest's chat contacts at the survivor. Called by `MergeGuests`, inside its transaction. Returns how many
 * moved. See docs/35-ai-assistant/06-contacts.md#linking.
 */
class RepointGuestAiContacts
{
    public function __invoke(Guest $survivor, Guest $merged): int
    {
        return AiContact::query()
            ->where('property_id', $survivor->property_id)
            ->where('guest_id', $merged->id)
            ->update(['guest_id' => $survivor->id]);
    }
}
