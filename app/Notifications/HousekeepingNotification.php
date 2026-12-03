<?php

namespace App\Notifications;

use App\Enums\NotificationType;

/**
 * Tells a housekeeper that rooms were assigned to them (`RoomAssigned`), or tells staff who can block rooms that rooms
 * were flagged for maintenance (`RoomNeedsMaintenance`). One message covers every room of one action, so a bulk assign
 * sends one, not one per room. In-app only. It opens the housekeeping board.
 * See docs/04-notifications/05-in-app-notifications.md#notification-list.
 */
class HousekeepingNotification extends PropertyNotification
{
    /** Room numbers named in the body; the rest are counted. */
    private const int ROOMS_SHOWN = 10;

    /**
     * @param  list<string>  $roomNumbers
     */
    public function __construct(
        NotificationType $type,
        public string $propertyCode,
        public array $roomNumbers,
        public string $actorName,
    ) {
        parent::__construct($type);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => $this->type->value,
            'title' => $this->title(),
            'body' => $this->body(),
            'property_code' => $this->propertyCode,
            'url' => route('housekeeping.index', ['property' => $this->propertyCode]),
        ];
    }

    private function title(): string
    {
        $count = count($this->roomNumbers);
        $assigned = $this->type === NotificationType::RoomAssigned;

        if ($count === 1) {
            return $assigned
                ? __('Room :room assigned to you', ['room' => $this->roomNumbers[0]])
                : __('Room :room needs maintenance', ['room' => $this->roomNumbers[0]]);
        }

        return $assigned
            ? __(':count rooms assigned to you', ['count' => $count])
            : __(':count rooms need maintenance', ['count' => $count]);
    }

    private function body(): string
    {
        $by = $this->type === NotificationType::RoomAssigned
            ? __('Assigned by :name', ['name' => $this->actorName])
            : __('Flagged by :name', ['name' => $this->actorName]);

        if (count($this->roomNumbers) === 1) {
            return $by;
        }

        $shown = implode(', ', array_slice($this->roomNumbers, 0, self::ROOMS_SHOWN));
        $more = count($this->roomNumbers) - self::ROOMS_SHOWN;
        $rooms = $more > 0 ? __('Rooms :rooms and :more more', ['rooms' => $shown, 'more' => $more]) : __('Rooms :rooms', ['rooms' => $shown]);

        return $rooms.' · '.$by;
    }
}
