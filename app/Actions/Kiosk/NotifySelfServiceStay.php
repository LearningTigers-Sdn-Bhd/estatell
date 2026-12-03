<?php

namespace App\Actions\Kiosk;

use App\Enums\NotificationType;
use App\Models\ReservationUnit;
use App\Notifications\SelfServiceStayNotification;
use App\Services\Kiosk\KioskStays;
use App\Services\Staff\PropertyStaff;
use Illuminate\Support\Facades\Notification;

class NotifySelfServiceStay
{
    public function __construct(private PropertyStaff $propertyStaff, private KioskStays $stays) {}

    /**
     * Tell staff that a guest checked in (`SelfCheckedIn`) or booked a walk-in (`WalkInBooked`) by themselves, on a kiosk
     * or the concierge page. The recipients are the active staff of the property who hold the type's permission. The
     * notification applies the property and user preferences and is sent after the caller's transaction commits.
     * See docs/04-notifications/05-in-app-notifications.md.
     */
    public function __invoke(ReservationUnit $stay, NotificationType $type, bool $onKiosk): void
    {
        $stay->loadMissing(['property', 'reservation']);

        $message = new SelfServiceStayNotification(
            $type,
            $stay->reservation_id,
            $stay->reservation->reference,
            $stay->property->code,
            $this->stays->guest($stay)?->full_name,
            $this->stays->roomNumber($stay),
            $onKiosk,
        );

        Notification::send($this->propertyStaff->withPermission($stay->property_id, (string) $type->recipientPermission()), $message);
    }
}
