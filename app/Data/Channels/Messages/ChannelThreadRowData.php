<?php

namespace App\Data\Channels\Messages;

use App\Enums\ChannelMessageSender;
use App\Models\ChannelMessageThread;
use Illuminate\Support\Str;
use Spatie\LaravelData\Data;

/**
 * One OTA guest chat in the OTA messages tab. `waiting` is true while the guest has the last word.
 */
class ChannelThreadRowData extends Data
{
    public function __construct(
        public int $id,
        public string $channel,
        public ?string $guestName,
        public ?string $lastMessage,
        public ?string $lastMessageAt,
        public bool $waiting,
        public bool $isClosed,
        public int $messageCount,
        public ?string $reservationReference,
        public ?string $reservationUrl,
    ) {}

    /**
     * @param  array<string, string>  $names  The OTA names by the provider's code
     */
    public static function fromModel(ChannelMessageThread $thread, array $names, bool $withLinks): self
    {
        $last = $thread->latestMessage;

        return new self(
            id: $thread->id,
            channel: $names[$thread->provider] ?? $thread->provider,
            guestName: $thread->guest_name,
            lastMessage: $last === null ? null : ($last->body === null ? null : Str::limit($last->body, 140)),
            lastMessageAt: $thread->last_message_at?->toIso8601String(),
            waiting: ! $thread->is_closed && $thread->last_sender === ChannelMessageSender::Guest,
            isClosed: $thread->is_closed,
            messageCount: $thread->message_count,
            reservationReference: $thread->reservation?->reference,
            reservationUrl: $withLinks && $thread->reservation !== null ? route('reservations.show', [$thread->property, $thread->reservation], absolute: false) : null,
        );
    }
}
