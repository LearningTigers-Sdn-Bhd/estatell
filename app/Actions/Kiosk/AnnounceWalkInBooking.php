<?php

namespace App\Actions\Kiosk;

use App\Actions\Notifications\SendGuestEmail;
use App\Actions\Webhooks\TriggerWebhook;
use App\Enums\GuestEmail;
use App\Enums\NotificationType;
use App\Enums\StayType;
use App\Enums\WebhookEvent;
use App\Models\KioskWalkInHold;
use App\Models\Reservation;
use App\Notifications\ConciergeWalkInConfirmed;
use App\Services\Kiosk\KioskStays;
use Illuminate\Support\Str;

/**
 * Send `booking.created` for a walk-in once its hold is kept: the first payment or the check-in, whichever comes first.
 * `BookWalkIn` holds the room with an empty booker and sends nothing, so listeners get one `booking.created` with the
 * booker's name, email and phone from the ID step, and a hold nobody pays sends nothing at all. `announced_at` makes
 * a second payment or a check-in after the payment send nothing more. It also emails the guest the booking number and the
 * link to check in, when the ID step left an address, and tells reservation staff (`WalkInBooked`). Does nothing for a
 * booking with no walk-in hold.
 * Called inside the caller's transaction. See docs/32-webhooks/01-outgoing-webhooks.md#events.
 */
class AnnounceWalkInBooking
{
    public function __invoke(int $propertyId, int $reservationId): void
    {
        // Every room of the reservation has a hold; they are announced together, once.
        $holds = KioskWalkInHold::query()
            ->where('property_id', $propertyId)
            ->whereNull('released_at')
            ->whereHas('stay', fn ($stays) => $stays->where('property_id', $propertyId)->where('reservation_id', $reservationId))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        $hold = $holds->first();

        if ($hold === null || $holds->contains(fn (KioskWalkInHold $roomHold): bool => $roomHold->announced_at !== null)) {
            return;
        }

        KioskWalkInHold::query()->whereKey($holds->modelKeys())->update(['announced_at' => now()]);

        app(TriggerWebhook::class)(WebhookEvent::BookingCreated, $propertyId, Reservation::class, $reservationId);

        if ($hold->stay !== null) {
            app(NotifySelfServiceStay::class)($hold->stay, NotificationType::WalkInBooked, onKiosk: $hold->kiosk_id !== null);
        }

        $this->confirmByEmail($hold);
    }

    private function confirmByEmail(KioskWalkInHold $hold): void
    {
        $stay = $hold->stay()->with(['property.settings', 'roomType', 'reservation'])->first();
        $guest = $stay === null ? null : app(KioskStays::class)->guest($stay);

        if ($stay === null || $guest === null || blank($guest->email)) {
            return;
        }

        $dayUse = $stay->stay_type === StayType::DayUse;

        app(SendGuestEmail::class)($stay->property_id, $stay->reservation, GuestEmail::WalkInConfirmed, $guest->email, new ConciergeWalkInConfirmed(
            $stay->property->name,
            Str::of($guest->full_name)->trim()->before(' ')->toString() ?: __('guest'),
            $stay->reservation->reference,
            $stay->reservation->short_code,
            $stay->roomType->name,
            $stay->arrival_date->toDateString(),
            $dayUse ? null : $stay->departure_date->toDateString(),
            $dayUse ? substr($stay->arrival_time, 0, 5) : null,
            app(IssueBookingPreCheckInToken::class)($stay),
        ));
    }
}
