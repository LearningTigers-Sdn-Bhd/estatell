<?php

namespace App\Actions\Notifications;

use Illuminate\Notifications\DatabaseNotification;

/**
 * Moves an archived in-app notification back to the list. Returns false when it was not archived.
 */
class RestoreNotification
{
    public function __invoke(DatabaseNotification $notification): bool
    {
        if ($notification->getAttribute('archived_at') === null) {
            return false;
        }

        $notification->forceFill(['archived_at' => null])->save();

        return true;
    }
}
