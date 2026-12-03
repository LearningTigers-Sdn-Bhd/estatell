<?php

namespace App\Enums;

/**
 * The tabs of the in-app notification sheet. All and Unread leave out archived rows.
 * See docs/04-notifications/05-in-app-notifications.md#sheet.
 */
enum NotificationInboxTab: string
{
    case All = 'all';
    case Unread = 'unread';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::All => __('All'),
            self::Unread => __('Unread'),
            self::Archived => __('Archived'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $tab): array => ['value' => $tab->value, 'label' => $tab->label()],
            self::cases(),
        );
    }
}
