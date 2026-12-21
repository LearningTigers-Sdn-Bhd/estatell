<?php

namespace App\Data\Channels\Messages;

use App\Models\ChannelMessage;
use Spatie\LaravelData\Data;

/**
 * One message of an OTA guest chat. `body` is null after the 90-day purge, or for an attachment only.
 */
class ChannelMessageData extends Data
{
    public function __construct(
        public int $id,
        public string $sender,
        public string $senderLabel,
        public ?string $body,
        public int $attachmentCount,
        public ?string $sentBy,
        public string $sentAt,
    ) {}

    public static function fromModel(ChannelMessage $message): self
    {
        return new self(
            id: $message->id,
            sender: $message->sender->value,
            senderLabel: $message->sender->label(),
            body: $message->body,
            attachmentCount: $message->attachment_count,
            sentBy: $message->sentBy?->name,
            sentAt: $message->sent_at->toIso8601String(),
        );
    }
}
