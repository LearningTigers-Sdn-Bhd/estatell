<?php

namespace App\Enums;

/**
 * How a reminder run ended. See docs/38-guest-emails/05-automatic-emails.md#storage.
 */
enum GuestEmailReminderOutcome: string
{
    case Sent = 'sent';
    case Skipped = 'skipped';
}
