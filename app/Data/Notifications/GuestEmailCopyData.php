<?php

namespace App\Data\Notifications;

use App\Data\Shared\BadgeData;
use App\Models\GuestEmailSend;
use Spatie\LaravelData\Data;

/**
 * A guest email as the guest got it, for the copy Sheet of Sent emails. See docs/38-guest-emails/04-sent-emails.md.
 */
class GuestEmailCopyData extends Data
{
    /**
     * @param  list<string>  $to
     * @param  list<string>  $cc
     * @param  list<string>  $bcc
     */
    public function __construct(
        public int $id,
        public string $email,
        public string $subject,
        public string $from,
        public array $to,
        public array $cc,
        public array $bcc,
        public BadgeData $status,
        public ?string $reason,
        /** In the property's time zone, for example `2026-10-14T20:00:00+08:00`. */
        public string $sentAt,
        public string $html,
        public ?int $reservationId,
        public ?string $reservationReference,
    ) {}

    /**
     * Expects {@see GuestEmailSendRowData::RELATIONS} loaded.
     */
    public static function fromModel(GuestEmailSend $send, string $timeZone): self
    {
        $recipients = $send->recipientList();

        return new self(
            id: $send->id,
            email: $send->email->label(),
            subject: $send->subject,
            from: $send->from_address,
            to: $recipients['to'],
            cc: $recipients['cc'],
            bcc: $recipients['bcc'],
            status: GuestEmailSendRowData::status($send),
            reason: $send->error?->label(),
            sentAt: $send->sent_at->setTimezone($timeZone)->toIso8601String(),
            html: $send->body_html,
            reservationId: $send->reservation_id,
            reservationReference: $send->reservation?->reference,
        );
    }
}
