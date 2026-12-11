<?php

namespace App\Actions\Notifications;

use App\Models\GuestEmailSend;
use App\Models\Reservation;
use Illuminate\Database\Eloquent\Builder;

/**
 * Delete the Sent emails copies that hold a guest's personal data, when that data is removed: every copy the property
 * sent to the guest's address, and every copy about a booking the guest made, whatever address it went to (an older
 * address, or a cc). Returns how many were deleted. See docs/38-guest-emails/04-sent-emails.md#retention.
 */
class ForgetGuestEmailSends
{
    public function __invoke(int $propertyId, string $email, int $guestId): int
    {
        $email = trim($email);

        return GuestEmailSend::query()
            ->where('property_id', $propertyId)
            ->where(fn (Builder $query): Builder => $query
                ->whereIn('reservation_id', Reservation::query()->select('id')->where('property_id', $propertyId)->where('booker_guest_id', $guestId))
                ->when($email !== '', fn (Builder $byAddress): Builder => $byAddress->orWhereBlind('recipient', GuestEmailSend::RECIPIENT_INDEX, $email)))
            ->get()
            ->each(fn (GuestEmailSend $send) => $send->delete())
            ->count();
    }
}
