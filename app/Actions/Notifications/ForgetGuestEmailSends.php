<?php

namespace App\Actions\Notifications;

use App\Models\GuestEmailSend;

/**
 * Delete the Sent emails copies a property sent to one address, when the guest's personal data is removed. The copies
 * hold the guest's name and booking details, so they go with the guest. Returns how many were deleted.
 * See docs/38-guest-emails/04-sent-emails.md#retention.
 */
class ForgetGuestEmailSends
{
    public function __invoke(int $propertyId, string $email): int
    {
        if (trim($email) === '') {
            return 0;
        }

        return GuestEmailSend::query()
            ->where('property_id', $propertyId)
            ->whereBlind('recipient', GuestEmailSend::RECIPIENT_INDEX, trim($email))
            ->get()
            ->each(fn (GuestEmailSend $send) => $send->delete())
            ->count();
    }
}
