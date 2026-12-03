<?php

namespace App\Notifications;

use App\Enums\NotificationType;

/**
 * Tells staff that an outside system stopped working or refused something: an OTA booking that could not be matched,
 * the AI key, an e-invoice, the accounting sync or a door PIN or card. The sender writes the title, body and link, so
 * one class serves every type. In-app only. See docs/04-notifications/05-in-app-notifications.md#notification-list.
 */
class ConnectionProblemNotification extends PropertyNotification
{
    public function __construct(
        NotificationType $type,
        public string $propertyCode,
        public string $title,
        public string $body,
        public string $url,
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
            'title' => $this->title,
            'body' => $this->body,
            'property_code' => $this->propertyCode,
            'url' => $this->url,
        ];
    }
}
