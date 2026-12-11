<?php

namespace App\Actions\Notifications;

use App\Models\GuestEmailSend;
use App\Services\Notifications\MillionSendInsights;

/**
 * Save MillionSend's content score of a sent guest email, and whether it looked like a promotion, on its
 * `guest_email_sends` row. Sending health and the owner warning read them. A send with no MillionSend id, or one
 * already scored, is left as it is. See docs/38-guest-emails/08-deliverability.md#the-score.
 */
class FetchEmailInsights
{
    public function __construct(private MillionSendInsights $insights) {}

    public function __invoke(int $guestEmailSendId): void
    {
        $send = GuestEmailSend::query()->with('mailEvent')->find($guestEmailSendId);
        $providerId = $send?->mailEvent?->provider_message_id;

        if ($send === null || $send->content_score !== null || blank($providerId) || ! $this->insights->isAvailable()) {
            return;
        }

        $insights = $this->insights->for($providerId);

        $send->forceFill(['content_score' => $insights['score'], 'marketing' => $insights['marketing']])->save();
    }
}
