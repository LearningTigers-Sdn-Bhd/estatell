<?php

namespace App\Notifications;

use App\Enums\NotificationType;
use Illuminate\Support\Str;

/**
 * Tells staff about a guest request: a new one from the guest's own page, one given to them, and the guest's check-out
 * and refund requests. In-app only. The data is copied in, so the message does not depend on the request when it is
 * built. New and assigned requests open the Requests list; check-out and refund requests open the reservation, where
 * staff act on them. See docs/04-notifications/05-in-app-notifications.md#notification-list.
 */
class GuestRequestNotification extends PropertyNotification
{
    private const int DETAILS_LIMIT = 200;

    public function __construct(
        NotificationType $type,
        public int $requestId,
        public string $propertyCode,
        public string $requestTypeLabel,
        public string $details,
        public ?string $roomNumber,
        public ?string $guestName,
        public ?int $reservationId,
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
            'guest_request_id' => $this->requestId,
            'reservation_id' => $this->reservationId,
            'property_code' => $this->propertyCode,
            'url' => $this->url(),
        ];
    }

    private function title(): string
    {
        $guest = $this->guestName ?? __('A guest');

        return match ($this->type) {
            NotificationType::GuestRequestAssigned => __('Guest request assigned to you: :type', ['type' => $this->requestTypeLabel]),
            NotificationType::CheckOutRequested => __(':guest asks to check out', ['guest' => $guest]),
            NotificationType::RefundRequested => __(':guest asks for a refund', ['guest' => $guest]),
            default => __('New guest request: :type', ['type' => $this->requestTypeLabel]),
        };
    }

    private function body(): string
    {
        $parts = array_filter([
            $this->roomNumber === null ? null : __('Room :room', ['room' => $this->roomNumber]),
            Str::limit(trim($this->details), self::DETAILS_LIMIT),
        ], fn (?string $part): bool => filled($part));

        return implode(' · ', $parts);
    }

    private function url(): string
    {
        $opensReservation = in_array($this->type, [NotificationType::CheckOutRequested, NotificationType::RefundRequested], true);

        return $opensReservation && $this->reservationId !== null
            ? route('reservations.show', ['property' => $this->propertyCode, 'reservation' => $this->reservationId])
            : route('guest-requests.index', ['property' => $this->propertyCode]);
    }
}
