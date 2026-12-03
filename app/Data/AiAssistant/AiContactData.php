<?php

namespace App\Data\AiAssistant;

use App\Models\AiContact;
use Spatie\LaravelData\Data;

/**
 * The contact page's header and Details tab. `name` is the guest's name once linked. The counts come from `AiContactList`.
 * See docs/35-ai-assistant/06-contacts.md#contact-page.
 */
class AiContactData extends Data
{
    public function __construct(
        public int $id,
        public ?string $name,
        public ?string $chatName,
        public ?int $guestId,
        public ?string $guestName,
        public bool $isGuestArchived,
        public ?string $phone,
        public string $channelLabel,
        public int $threads,
        public int $handovers,
        public string $firstSeenAt,
        public string $lastSeenAt,
    ) {}

    public static function fromModel(AiContact $contact): self
    {
        return new self(
            id: $contact->id,
            name: $contact->guest->full_name ?? $contact->name,
            chatName: $contact->name,
            guestId: $contact->guest_id,
            guestName: $contact->guest?->full_name,
            isGuestArchived: $contact->guest?->anonymized_at !== null,
            phone: $contact->phone,
            channelLabel: $contact->channel->label(),
            threads: (int) $contact->getAttribute('threads_count'),
            handovers: (int) $contact->getAttribute('handovers_count'),
            firstSeenAt: $contact->first_seen_at->toIso8601String(),
            lastSeenAt: $contact->last_seen_at->toIso8601String(),
        );
    }
}
