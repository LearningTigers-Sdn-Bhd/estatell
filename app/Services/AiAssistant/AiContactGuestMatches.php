<?php

namespace App\Services\AiAssistant;

use App\Data\AiAssistant\AiContactMatchData;
use App\Data\Guests\GuestOptionData;
use App\Models\AiContact;
use App\Models\Property;
use App\Services\Guests\GuestMatcher;
use App\Services\Guests\GuestStayHistory;

/**
 * The property's guests with the same phone as an unlinked contact. See docs/35-ai-assistant/06-contacts.md#linking.
 */
class AiContactGuestMatches
{
    public function __construct(private readonly GuestMatcher $matcher, private readonly GuestStayHistory $stayHistory) {}

    /**
     * @return list<AiContactMatchData>
     */
    public function find(Property $property, AiContact $contact): array
    {
        if ($contact->guest_id !== null || $contact->phone === null) {
            return [];
        }

        $guests = array_column($this->matcher->find($property, phone: $contact->phone), 'guest');
        $stays = $this->stayHistory->stayCounts($property, array_column($guests, 'id'));

        return array_map(fn ($guest): AiContactMatchData => new AiContactMatchData(GuestOptionData::fromModel($guest), $stays[$guest->id] ?? 0), $guests);
    }
}
