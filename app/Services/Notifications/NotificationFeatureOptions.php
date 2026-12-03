<?php

namespace App\Services\Notifications;

use App\Enums\NotificationFeature;
use App\Enums\PermissionEnum;
use App\Models\Property;
use App\Models\User;
use App\Services\Staff\GroupProperties;
use App\Services\Staff\StaffProperties;
use Laravel\Pennant\Feature;

/**
 * The features the in-app feature filter offers a user: features with notification types that are on at one of the
 * user's properties and that their role there can receive. A feature of types sent to one person (the owner, the staff
 * member who acted) counts once the user has received one. Reads only.
 * See docs/04-notifications/05-in-app-notifications.md#feature-filter.
 */
class NotificationFeatureOptions
{
    public function __construct(
        private StaffProperties $staffProperties,
        private GroupProperties $groupProperties,
        private NotificationInbox $inbox,
    ) {}

    /**
     * @return list<NotificationFeature>
     */
    public function availableFor(User $user): array
    {
        $properties = Property::query()->whereIn('id', $this->staffProperties->activePropertyIds($user))->get();

        if ($properties->isEmpty()) {
            return [];
        }

        $permissions = array_values(array_unique(array_merge(...array_map(
            fn (NotificationFeature $feature): array => $feature->recipientPermissions(),
            NotificationFeature::cases(),
        ))));
        $held = $this->groupProperties->permissionsFor($user, $properties, array_map(PermissionEnum::from(...), $permissions));
        $received = $this->inbox->receivedTypes($user);

        return array_values(array_filter(NotificationFeature::cases(), function (NotificationFeature $feature) use ($properties, $held, $received): bool {
            $types = $feature->storedTypes();

            if ($types === []) {
                return false;
            }

            if (array_intersect($types, $received) !== []) {
                return true;
            }

            foreach ($properties as $property) {
                if ($this->isOn($feature, $property) && array_intersect($feature->recipientPermissions(), $held[$property->id] ?? []) !== []) {
                    return true;
                }
            }

            return false;
        }));
    }

    private function isOn(NotificationFeature $feature, Property $property): bool
    {
        $switches = $feature->switches();

        return $switches === [] || Feature::for($property)->someAreActive($switches);
    }
}
