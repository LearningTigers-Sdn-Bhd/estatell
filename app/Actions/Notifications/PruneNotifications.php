<?php

namespace App\Actions\Notifications;

use Illuminate\Notifications\DatabaseNotification;

/**
 * Deletes old in-app notifications, daily: archived rows 90 days after they were archived, every other row one year
 * after it was saved. Returns how many rows were deleted. Running it again finds nothing more to delete.
 * See docs/04-notifications/05-in-app-notifications.md#data-model.
 */
class PruneNotifications
{
    public const int ARCHIVED_RETENTION_DAYS = 90;

    public const int RETENTION_DAYS = 365;

    public function __invoke(): int
    {
        return DatabaseNotification::query()
            ->where(fn ($query) => $query
                ->where('archived_at', '<', now()->subDays(self::ARCHIVED_RETENTION_DAYS))
                ->orWhere('created_at', '<', now()->subDays(self::RETENTION_DAYS)))
            ->delete();
    }
}
