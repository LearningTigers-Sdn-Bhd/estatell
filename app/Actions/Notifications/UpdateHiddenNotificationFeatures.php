<?php

namespace App\Actions\Notifications;

use App\Enums\NotificationFeature;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Saves the features the user hides from their in-app list. At least one feature stays shown, so hiding every
 * feature is refused and returns false. See docs/04-notifications/05-in-app-notifications.md#feature-filter.
 */
class UpdateHiddenNotificationFeatures
{
    /**
     * @param  list<NotificationFeature>  $hidden
     */
    public function __invoke(User $user, array $hidden): bool
    {
        $hidden = array_values(array_unique($hidden, SORT_REGULAR));

        if (count($hidden) >= count(NotificationFeature::cases())) {
            return false;
        }

        DB::transaction(function () use ($user, $hidden): void {
            $values = array_map(fn (NotificationFeature $feature): string => $feature->value, $hidden);

            $user->hiddenNotificationFeatures()->whereNotIn('feature', $values)->delete();

            foreach ($hidden as $feature) {
                $user->hiddenNotificationFeatures()->firstOrCreate(['feature' => $feature]);
            }
        });

        return true;
    }
}
