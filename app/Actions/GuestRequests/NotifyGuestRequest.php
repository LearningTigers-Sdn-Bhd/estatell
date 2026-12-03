<?php

namespace App\Actions\GuestRequests;

use App\Enums\NotificationType;
use App\Models\GuestRequest;
use App\Models\User;
use App\Notifications\GuestRequestNotification;
use App\Services\Kiosk\KioskStays;
use App\Services\Staff\PropertyStaff;
use Illuminate\Support\Facades\Notification;

class NotifyGuestRequest
{
    public function __construct(private PropertyStaff $propertyStaff, private KioskStays $stays) {}

    /**
     * Tell staff about a guest request. `GuestRequestAssigned` goes to `$assignee` only; the other types go to the active
     * staff of the property who hold the type's permission. The notification applies the property and user preferences
     * and is sent after the caller's transaction commits. See docs/04-notifications/05-in-app-notifications.md.
     */
    public function __invoke(GuestRequest $request, NotificationType $type, ?User $assignee = null): void
    {
        $request->loadMissing(['property', 'room', 'stay']);
        $stay = $request->stay;

        $message = new GuestRequestNotification(
            $type,
            $request->id,
            $request->property->code,
            $request->type->label(),
            $request->details,
            $request->room?->number,
            $stay === null ? null : $this->stays->guest($stay)?->full_name,
            $stay?->reservation_id,
        );

        $recipients = $type === NotificationType::GuestRequestAssigned
            ? collect([$assignee])->filter()
            : $this->propertyStaff->withPermission($request->property_id, (string) $type->recipientPermission());

        Notification::send($recipients, $message);
    }
}
