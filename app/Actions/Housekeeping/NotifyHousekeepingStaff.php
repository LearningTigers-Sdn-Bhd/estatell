<?php

namespace App\Actions\Housekeeping;

use App\Enums\NotificationType;
use App\Models\Property;
use App\Models\Room;
use App\Models\User;
use App\Notifications\HousekeepingNotification;
use App\Services\Staff\PropertyStaff;
use Illuminate\Support\Facades\Notification;

class NotifyHousekeepingStaff
{
    public function __construct(private PropertyStaff $propertyStaff) {}

    /**
     * Send one message for the rooms of one action. `RoomAssigned` goes to `$assignee` only, unless they assigned the
     * rooms themselves. `RoomNeedsMaintenance` goes to the active staff of the property with `rooms.block`, except the
     * person who flagged them. Nothing is sent without rooms. The notification applies the property and user
     * preferences and is sent after the caller's transaction commits. See docs/04-notifications/05-in-app-notifications.md.
     *
     * @param  list<Room>  $rooms  Rooms of one property.
     */
    public function __invoke(NotificationType $type, User $actor, array $rooms, ?User $assignee = null): void
    {
        if ($rooms === []) {
            return;
        }

        $propertyId = $rooms[0]->property_id;
        $recipients = $type === NotificationType::RoomAssigned
            ? collect([$assignee])->filter(fn (?User $user): bool => $user !== null && $user->id !== $actor->id)
            : $this->propertyStaff->withPermission($propertyId, (string) $type->recipientPermission())->reject(fn (User $user): bool => $user->id === $actor->id);

        if ($recipients->isEmpty()) {
            return;
        }

        $message = new HousekeepingNotification(
            $type,
            Property::query()->whereKey($propertyId)->value('code'),
            array_map(fn (Room $room): string => $room->number, $rooms),
            $actor->name,
        );

        Notification::send($recipients, $message);
    }
}
