<?php

namespace App\Data\Notifications;

use App\Enums\NotificationFeature;
use App\Enums\NotificationType;
use App\Services\Notifications\NotificationInbox;
use Illuminate\Notifications\DatabaseNotification;
use Spatie\LaravelData\Data;

/**
 * One row of the in-app notification sheet. See docs/04-notifications/05-in-app-notifications.md#sheet.
 */
class NotificationItemData extends Data
{
    public function __construct(
        public string $id,
        public string $type,
        public ?NotificationFeature $feature,
        public ?string $featureLabel,
        public ?string $featureIcon,
        public string $icon,
        public string $tone,
        public string $title,
        public ?string $body,
        public string $propertyCode,
        public string $propertyName,
        public ?string $url,
        public bool $read,
        public bool $archived,
        public string $createdAt,
    ) {}

    /**
     * @param  array<string, string>  $propertyNames  Property names by code.
     */
    public static function fromModel(DatabaseNotification $notification, NotificationInbox $inbox, array $propertyNames): self
    {
        /** @var array<string, mixed> $data */
        $data = $notification->data;
        $type = (string) ($data['type'] ?? '');
        $feature = NotificationType::tryFrom($type)?->feature() ?? (in_array($type, NotificationFeature::POS_TYPES, true) ? NotificationFeature::Pos : null);
        $propertyCode = (string) ($data['property_code'] ?? '');

        return new self(
            id: (string) $notification->id,
            type: $type,
            feature: $feature,
            featureLabel: $feature?->label(),
            featureIcon: $feature?->icon(),
            icon: NotificationType::tryFrom($type)?->icon() ?? $feature?->icon() ?? 'bell',
            tone: NotificationType::tryFrom($type)?->tone() ?? ($feature === NotificationFeature::Pos ? 'warning' : 'neutral'),
            title: (string) ($data['title'] ?? ''),
            body: isset($data['body']) && is_string($data['body']) ? $data['body'] : null,
            propertyCode: $propertyCode,
            propertyName: $propertyNames[$propertyCode] ?? $propertyCode,
            url: $inbox->link($notification),
            read: $notification->read_at !== null,
            archived: $notification->getAttribute('archived_at') !== null,
            createdAt: $notification->created_at?->toIso8601String() ?? '',
        );
    }
}
