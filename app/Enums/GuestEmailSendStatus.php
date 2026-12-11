<?php

namespace App\Enums;

/**
 * Where a guest email stands before MillionSend reports on it. Once the mail log row is linked, its `MailStatus` is what
 * staff see. See docs/38-guest-emails/04-sent-emails.md#storage.
 */
enum GuestEmailSendStatus: string
{
    case Queued = 'queued';
    case Skipped = 'skipped';
    case Failed = 'failed';
    case Sent = 'sent';

    public function label(): string
    {
        return match ($this) {
            self::Queued => __('Queued'),
            self::Skipped => __('Skipped'),
            self::Failed => __('Failed'),
            self::Sent => __('Sent'),
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Queued => Tone::Neutral,
            self::Skipped => Tone::Warning,
            self::Failed => Tone::Danger,
            self::Sent => Tone::Info,
        };
    }

    /**
     * A queued email becomes sent or failed once the mailer has it. Skipped, sent and failed are final.
     */
    public function canTransitionTo(self $status): bool
    {
        return $this === self::Queued && in_array($status, [self::Sent, self::Failed], true);
    }
}
