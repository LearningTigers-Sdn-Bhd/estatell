<?php

namespace App\Services\Notifications;

use App\Enums\NotificationFeature;
use App\Models\HiddenNotificationFeature;
use App\Models\Property;
use App\Models\User;
use App\Services\Staff\StaffProperties;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\URL;

/**
 * Reads a staff user's in-app notifications for the bell and the sheet. A row shows when the user may still open its
 * property and its type belongs to a feature the user shows, or nobody can turn it off. Rows with no property, and
 * types outside the staff features, never show. Reads only.
 * See docs/04-notifications/05-in-app-notifications.md.
 */
class NotificationInbox
{
    public function __construct(private StaffProperties $staffProperties) {}

    /**
     * The rows the user may see, newest first. Pass `$showHidden` to include the features the user hides ("Show all").
     *
     * @return Builder<DatabaseNotification>
     */
    public function visible(User $user, bool $showHidden = false): Builder
    {
        return DatabaseNotification::query()
            ->whereMorphedTo('notifiable', $user)
            ->whereIn('data->property_code', Property::query()->select('code')->whereIn('id', $this->staffProperties->activePropertyIds($user)))
            ->whereIn('data->type', $this->shownTypes($user, $showHidden))
            ->latest();
    }

    /**
     * The number on the bell: unread rows that are not archived, in the features the user shows.
     */
    public function unreadCount(User $user): int
    {
        return $this->visible($user)->reorder()->whereNull('read_at')->whereNull('archived_at')->count();
    }

    /**
     * The row's link rebuilt on the current host, since saved links keep the host they were sent from. Null when the
     * notification has no link.
     */
    public function link(DatabaseNotification $notification): ?string
    {
        $stored = $notification->data['url'] ?? null;
        $parts = is_string($stored) && $stored !== '' ? parse_url($stored) : false;

        if ($parts === false) {
            return null;
        }

        $path = ($parts['path'] ?? '/')
            .(isset($parts['query']) ? '?'.$parts['query'] : '')
            .(isset($parts['fragment']) ? '#'.$parts['fragment'] : '');

        return URL::to($path);
    }

    /**
     * The stored types the list shows: every staff feature type, less the features the user hides, but always the
     * required types.
     *
     * @return list<string>
     */
    private function shownTypes(User $user, bool $showHidden): array
    {
        $hidden = $showHidden ? [] : $user->hiddenNotificationFeatures()->get()
            ->map(fn (HiddenNotificationFeature $row): NotificationFeature => $row->feature)
            ->all();

        $types = [];

        foreach (NotificationFeature::cases() as $feature) {
            if (! in_array($feature, $hidden, true)) {
                array_push($types, ...$feature->storedTypes());
            }
        }

        return array_values(array_unique([...$types, ...NotificationFeature::requiredStoredTypes()]));
    }
}
