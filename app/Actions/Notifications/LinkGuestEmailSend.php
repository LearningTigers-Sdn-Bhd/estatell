<?php

namespace App\Actions\Notifications;

use App\Enums\GuestEmailSendError;
use App\Enums\GuestEmailSendStatus;
use App\Enums\MailStatus;
use App\Jobs\FetchEmailInsightsJob;
use App\Models\GuestEmailSend;
use App\Models\MailEvent;

/**
 * Link a guest email's copy to the mail log row of its send, so Sent emails shows the delivery status MillionSend
 * reports. A send MillionSend refused (sending paused) marks the copy failed. Runs when the mail leaves, with the id
 * the `X-Estatell-Guest-Email-Send` header carries. A send that went out queues `FetchEmailInsightsJob` a minute later
 * for its content score. See docs/38-guest-emails/04-sent-emails.md#sending.
 */
class LinkGuestEmailSend
{
    public function __invoke(int $guestEmailSendId, MailEvent $event): void
    {
        $send = GuestEmailSend::query()->find($guestEmailSendId);

        if ($send === null || $send->mail_event_id !== null) {
            return;
        }

        $failed = $event->status === MailStatus::Failed;
        $status = $failed ? GuestEmailSendStatus::Failed : GuestEmailSendStatus::Sent;

        $send->forceFill([
            'mail_event_id' => $event->id,
            'status' => $send->status->canTransitionTo($status) ? $status : $send->status,
            'error' => $failed ? GuestEmailSendError::SendingPaused : $send->error,
        ])->save();

        if (! $failed && filled($event->provider_message_id)) {
            FetchEmailInsightsJob::dispatch($send->id)->delay(now()->addMinute());
        }
    }
}
