<?php

namespace App\Actions\Notifications;

use App\Enums\NotificationInboxTab;
use App\Models\User;
use App\Services\Notifications\NotificationInbox;

/**
 * Marks as read only the rows the sheet shows: the tab, and the hidden features only when "Show all" is on.
 * Returns how many rows changed.
 */
class MarkAllNotificationsRead
{
    public function __construct(private NotificationInbox $inbox) {}

    public function __invoke(User $user, NotificationInboxTab $tab, bool $showHidden): int
    {
        return $this->inbox->tab($user, $tab, $showHidden)->reorder()->whereNull('read_at')->update(['read_at' => now()]);
    }
}
