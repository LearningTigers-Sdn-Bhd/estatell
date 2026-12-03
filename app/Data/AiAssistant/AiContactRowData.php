<?php

namespace App\Data\AiAssistant;

use App\Models\AiContact;
use Spatie\LaravelData\Data;

/**
 * One contact in the Contacts tab. A linked contact shows the guest's name. The counts come from `AiContactList`.
 * See docs/35-ai-assistant/06-contacts.md#contacts-tab.
 */
class AiContactRowData extends Data
{
    public function __construct(
        public int $id,
        public ?string $name,
        public bool $isLinked,
        public ?string $phone,
        public string $channelLabel,
        public int $threads,
        public int $handovers,
        public string $lastSeenAt,
    ) {}

    public static function fromModel(AiContact $contact): self
    {
        return new self(
            id: $contact->id,
            name: $contact->guest->full_name ?? $contact->name,
            isLinked: $contact->guest_id !== null,
            phone: $contact->phone,
            channelLabel: $contact->channel->label(),
            threads: (int) $contact->getAttribute('threads_count'),
            handovers: (int) $contact->getAttribute('handovers_count'),
            lastSeenAt: $contact->last_seen_at->toIso8601String(),
        );
    }
}
