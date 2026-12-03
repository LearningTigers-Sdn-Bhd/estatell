<?php

namespace App\Services\Notifications;

use App\Enums\NotificationChannel;
use App\Enums\NotificationType;
use App\Models\Property;
use App\Models\PropertyMembership;
use App\Models\PropertyNotificationSetting;
use App\Models\User;
use App\Models\UserNotificationPreference;

class NotificationPreferences
{
    /**
     * Resolve the enabled Laravel notification channels for a user. `$property` is the property the news is about, whose
     * settings apply; without one, the user's home property.
     *
     * @return list<string>
     */
    public function channelsFor(User $user, NotificationType $type, ?Property $property = null): array
    {
        $property ??= $user->property;

        if ($user->is_admin || $property === null) {
            return [];
        }

        return array_values(array_map(
            fn (NotificationChannel $channel): string => $channel->value,
            array_filter($type->channels(), fn (NotificationChannel $channel): bool => $this->userEnabled($user, $type, $channel, $property)),
        ));
    }

    public function propertyEnabled(Property $property, NotificationType $type, NotificationChannel $channel): bool
    {
        if (! in_array($channel, $type->channels(), true)) {
            return false;
        }

        if (! $type->canOptOut($channel)) {
            return true;
        }

        $property->loadMissing('notificationSettings');

        $setting = $property->notificationSettings->first(
            fn (PropertyNotificationSetting $setting): bool => $setting->type === $type && $setting->channel === $channel,
        );

        return $setting->enabled ?? $type->defaultEnabled($channel);
    }

    /**
     * The first property the user may open that has this channel on, else null: what the user may turn off for
     * themselves on their account page, which covers all their properties.
     */
    public function enablingProperty(User $user, NotificationType $type, NotificationChannel $channel): ?Property
    {
        $user->loadMissing('memberships.property.notificationSettings');

        return $user->memberships
            ->whereNull('deactivated_at')
            ->map(fn (PropertyMembership $membership): Property => $membership->property)
            ->first(fn (Property $property): bool => $this->propertyEnabled($property, $type, $channel));
    }

    public function userEnabled(User $user, NotificationType $type, NotificationChannel $channel, ?Property $property = null): bool
    {
        $property ??= $user->property;

        if ($user->is_admin || $property === null) {
            return false;
        }

        if (! $this->propertyEnabled($property, $type, $channel)) {
            return false;
        }

        if (! $type->canOptOut($channel)) {
            return true;
        }

        $user->loadMissing('notificationPreferences');

        $preference = $user->notificationPreferences->first(
            fn (UserNotificationPreference $preference): bool => $preference->type === $type && $preference->channel === $channel,
        );

        return $preference->enabled ?? $type->defaultEnabled($channel);
    }
}
