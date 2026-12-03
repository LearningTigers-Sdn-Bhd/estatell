<?php

namespace App\Actions\Notifications;

use Illuminate\Notifications\DatabaseNotification;

/**
 * Marks one in-app notification as unread again. Returns false when it already was.
 */
class MarkNotificationUnread
{
    public function __invoke(DatabaseNotification $notification): bool
    {
        if ($notification->read_at === null) {
            return false;
        }

        $notification->forceFill(['read_at' => null])->save();

        return true;
    }
}
