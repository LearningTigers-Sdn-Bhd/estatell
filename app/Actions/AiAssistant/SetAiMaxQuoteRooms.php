<?php

namespace App\Actions\AiAssistant;

use App\Models\Property;
use App\Models\User;

/**
 * The hotel sets the most rooms one AI chat quote may hold, 1 to 10. A larger party is handed over as a group booking.
 * Returns false, writing nothing, when the value is unchanged. See docs/35-ai-assistant/01-overview.md#settings.
 */
class SetAiMaxQuoteRooms
{
    public function __invoke(User $user, Property $property, int $maxRooms): bool
    {
        $settings = $property->settings()->firstOrNew();
        $previous = $settings->exists ? $settings->ai_max_quote_rooms : null;

        if ($previous === $maxRooms) {
            return false;
        }

        $settings->ai_max_quote_rooms = $maxRooms;
        $settings->save();

        activity()
            ->performedOn($property)
            ->causedBy($user)
            ->event('ai-assistant.max-quote-rooms-set')
            ->withProperties(['property_id' => $property->id, 'from' => $previous, 'to' => $maxRooms])
            ->log('AI assistant max rooms in one chat quote set');

        return true;
    }
}
