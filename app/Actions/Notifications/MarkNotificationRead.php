<?php

namespace App\Actions\Notifications;

use Illuminate\Notifications\DatabaseNotification;

/**
 * Marks one in-app notification as read. Returns false when it already was.
 */
class MarkNotificationRead
{
    public function __invoke(DatabaseNotification $notification): bool
    {
        if ($notification->read_at !== null) {
            return false;
        }

        $notification->forceFill(['read_at' => now()])->save();

        return true;
    }
}
