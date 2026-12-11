<?php

namespace App\Data\Notifications;

use App\Models\Property;
use Spatie\LaravelData\Data;

/**
 * Settings › Emails › General › Sender: what the property saved, and the defaults an empty field falls back to.
 * See docs/38-guest-emails/06-sending.md#sender.
 */
class GuestEmailSenderSettingsData extends Data
{
    public function __construct(
        public ?string $senderName,
        public ?string $replyTo,
        public string $defaultSenderName,
        public ?string $defaultReplyTo,
        public string $sendsFrom,
    ) {}

    /**
     * Expects `emailSetting` loaded.
     */
    public static function forProperty(Property $property, GuestEmailSenderData $sender): self
    {
        return new self(
            senderName: $property->emailSetting?->sender_name,
            replyTo: $property->emailSetting?->reply_to,
            defaultSenderName: $property->name,
            defaultReplyTo: $property->contact_email,
            sendsFrom: $sender->address,
        );
    }
}
