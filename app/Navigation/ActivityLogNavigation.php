<?php

namespace App\Navigation;

use App\Data\Navigation\NavGroupData;
use App\Data\Navigation\NavItemData;
use App\Enums\PermissionEnum;
use App\Models\Property;
use App\Models\User;

/**
 * The Log context: Property › Changelogs and Sent emails (with `reservations.view`). It opens as a menu like every area.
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

        $items = [new NavItemData(
            title: __('Changelogs'),
            href: route('reports.activity-log', ['property' => $property->code], absolute: false),
            icon: 'activity',
            active: request()->routeIs('reports.activity-log'),
        )];

        if ($user->can(PermissionEnum::ReservationsView->value)) {
            $items[] = new NavItemData(
                title: __('Sent emails'),
                href: route('reports.sent-emails', ['property' => $property->code], absolute: false),
                icon: 'mail',
                active: request()->routeIs('reports.sent-emails'),
            );
        }

        return [new NavGroupData(label: __('Property'), items: $items)];
    }
}
