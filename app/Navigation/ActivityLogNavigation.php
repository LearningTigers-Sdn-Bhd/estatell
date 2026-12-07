<?php

namespace App\Navigation;

use App\Data\Navigation\NavGroupData;
use App\Data\Navigation\NavItemData;
use App\Enums\PermissionEnum;
use App\Models\Property;
use App\Models\User;

/**
 * The Log context: Property › Changelogs for now, with more logs to come. It opens as a menu like every area.
 * See docs/design-system/09-app-shell.md.
 */
class ActivityLogNavigation
{
    /**
     * @return list<NavGroupData>
     */
    public function groups(Property $property, User $user): array
    {
        if (! $user->can(PermissionEnum::ReportsView->value)) {
            return [];
        }

        return [
            new NavGroupData(label: __('Property'), items: [new NavItemData(
                title: __('Changelogs'),
                href: route('reports.activity-log', ['property' => $property->code], absolute: false),
                icon: 'activity',
                active: request()->routeIs('reports.activity-log'),
            )]),
        ];
    }
}
