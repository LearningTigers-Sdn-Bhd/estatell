<?php

namespace App\Actions\Notifications;

use App\Enums\GuestEmailSendError;
use App\Enums\GuestEmailSendStatus;
use App\Models\GuestEmailSend;

/**
 * Mark a guest email's copy failed when the mail could not be sent and will not be tried again: the queue gave up, or
 * a mail sent at once threw. Only a copy still queued moves. Returns whether it moved.
 * See docs/38-guest-emails/04-sent-emails.md#sending.
 */
class MarkGuestEmailSendFailed
{
    public function __invoke(int $guestEmailSendId): bool
    {
        return GuestEmailSend::query()
            ->whereKey($guestEmailSendId)
            ->where('status', GuestEmailSendStatus::Queued)
            ->update(['status' => GuestEmailSendStatus::Failed, 'error' => GuestEmailSendError::SendFailed, 'updated_at' => now()]) === 1;
    }
}
