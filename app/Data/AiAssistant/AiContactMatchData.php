<?php

namespace App\Data\AiAssistant;

use App\Data\Guests\GuestOptionData;
use Spatie\LaravelData\Data;

/**
 * A guest with the same phone as a contact. Only a suggestion. See docs/35-ai-assistant/06-contacts.md#linking.
 */
class AiContactMatchData extends Data
{
    public function __construct(
        public GuestOptionData $guest,
        public int $stays,
    ) {}
}
