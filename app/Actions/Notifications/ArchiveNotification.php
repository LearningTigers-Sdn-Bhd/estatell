<?php

namespace App\Actions\Notifications;

use Illuminate\Notifications\DatabaseNotification;

/**
 * Moves one in-app notification to the Archived tab. Returns false when it already was there.
 */
class ArchiveNotification
{
    public function __invoke(DatabaseNotification $notification): bool
    {
        if ($notification->getAttribute('archived_at') !== null) {
            return false;
        }

        $notification->forceFill(['archived_at' => now()])->save();

        return true;
    }
}
