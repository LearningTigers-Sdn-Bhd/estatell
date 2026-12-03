<?php

namespace App\Actions\Notifications;

use App\Enums\NotificationFeature;
use App\Models\User;
use App\Services\Notifications\NotificationFeatureOptions;
use Illuminate\Support\Facades\DB;

/**
 * Saves the features the user hides from their in-app list. At least one of the features the filter offers stays
 * shown, so hiding all of them is refused and returns false. See docs/04-notifications/05-in-app-notifications.md#feature-filter.
 */
class UpdateHiddenNotificationFeatures
{
    public function __construct(private NotificationFeatureOptions $options) {}

    /**
     * @param  list<NotificationFeature>  $hidden
     */
    public function __invoke(User $user, array $hidden): bool
    {
        $hidden = array_values(array_unique($hidden, SORT_REGULAR));

        $available = $this->options->availableFor($user);

        if ($available !== [] && array_diff(array_map(fn (NotificationFeature $feature): string => $feature->value, $available), array_map(fn (NotificationFeature $feature): string => $feature->value, $hidden)) === []) {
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
