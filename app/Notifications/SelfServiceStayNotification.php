<?php

namespace App\Notifications;

use App\Enums\NotificationType;

/**
 * Tells staff that a guest checked in, or booked a walk-in, by themselves on a kiosk or the concierge page. In-app
 * only. The data is copied in, so the message does not depend on the stay when it is built. It opens the reservation.
 * See docs/04-notifications/05-in-app-notifications.md#notification-list.
 */
class SelfServiceStayNotification extends PropertyNotification
{
    public function __construct(
        NotificationType $type,
        public int $reservationId,
        public string $reference,
        public string $propertyCode,
        public ?string $guestName,
        public ?string $roomNumber,
        public bool $onKiosk,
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
            'reservation_id' => $this->reservationId,
            'property_code' => $this->propertyCode,
            'url' => route('reservations.show', ['property' => $this->propertyCode, 'reservation' => $this->reservationId]),
        ];
    }

    private function title(): string
    {
        $guest = $this->guestName ?? __('A guest');

        return $this->type === NotificationType::WalkInBooked
            ? __(':guest booked a walk-in', ['guest' => $guest])
            : __(':guest checked in', ['guest' => $guest]);
    }

    private function body(): string
    {
        $place = $this->onKiosk ? __('On a kiosk') : __('On the concierge page');
        $parts = array_filter([
            __('Booking :reference', ['reference' => $this->reference]),
            $this->roomNumber === null ? null : __('Room :room', ['room' => $this->roomNumber]),
            $place,
        ]);

        return implode(' · ', $parts);
    }
}
