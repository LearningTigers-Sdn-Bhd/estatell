<?php

namespace App\Data\Notifications;

use App\Data\Shared\BadgeData;
use App\Models\GuestEmailSend;
use Spatie\LaravelData\Data;

/**
 * One row of Sent emails, on the reservation's Emails tab and in Log › Sent emails. The status is the delivery status
 * MillionSend reported once the mail log row is linked, else the copy's own. See docs/38-guest-emails/04-sent-emails.md.
 */
class GuestEmailSendRowData extends Data
{
    /** The relations {@see fromModel()} reads. */
    public const array RELATIONS = ['mailEvent:id,status', 'reservation:id,reference'];

    public function __construct(
        public int $id,
        /** In the property's time zone, for example `2026-10-14T20:00:00+08:00`. */
        public string $sentAt,
        public string $email,
        public string $recipient,
        /** Cc and Bcc, and any `to` after the first. */
        public int $moreRecipients,
        public BadgeData $status,
        public ?string $reason,
        public ?int $reservationId,
        public ?string $reservationReference,
    ) {}

    /**
     * Expects the {@see RELATIONS} loaded.
     */
    public static function fromModel(GuestEmailSend $send, string $timeZone): self
    {
        return new self(
            id: $send->id,
            sentAt: $send->sent_at->setTimezone($timeZone)->toIso8601String(),
            email: $send->email->label(),
            recipient: $send->recipient,
            moreRecipients: max(0, $send->recipient_count - 1),
            status: self::status($send),
            reason: $send->error?->label(),
            reservationId: $send->reservation_id,
            reservationReference: $send->reservation?->reference,
        );
    }

    public static function status(GuestEmailSend $send): BadgeData
    {
        return $send->mailEvent === null
            ? BadgeData::fromGuestEmailSendStatus($send->status)
            : BadgeData::fromMailStatus($send->mailEvent->status);
    }
}
