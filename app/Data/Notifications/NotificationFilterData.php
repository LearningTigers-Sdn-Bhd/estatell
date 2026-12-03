<?php

namespace App\Data\Notifications;

use App\Enums\NotificationFeature;
use App\Models\HiddenNotificationFeature;
use App\Models\User;
use App\Services\Notifications\NotificationFeatureOptions;
use App\Services\Notifications\NotificationInbox;
use Spatie\LaravelData\Data;

/**
 * The feature filter of the in-app sheet: the features it offers, which the user hides, and how many unread rows the
 * hidden features hold. See docs/04-notifications/05-in-app-notifications.md#feature-filter.
 */
class NotificationFilterData extends Data
{
    /**
     * @param  list<NotificationFeatureOptionData>  $features
     */
    public function __construct(
        public array $features,
        public int $hiddenUnreadCount,
    ) {}

    public static function forUser(User $user, NotificationFeatureOptions $options, NotificationInbox $inbox): self
    {
        $hidden = $user->hiddenNotificationFeatures()->get()
            ->map(fn (HiddenNotificationFeature $row): NotificationFeature => $row->feature)
            ->all();

        return new self(
            features: array_map(
                fn (NotificationFeature $feature): NotificationFeatureOptionData => NotificationFeatureOptionData::fromEnum($feature, array_values($hidden)),
                $options->availableFor($user),
            ),
            hiddenUnreadCount: $inbox->hiddenUnreadCount($user),
        );
    }
}
