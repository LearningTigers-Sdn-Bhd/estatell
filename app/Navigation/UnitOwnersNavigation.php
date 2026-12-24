<?php

namespace App\Navigation;

use App\Data\Navigation\NavGroupData;
use App\Data\Navigation\NavItemData;
use App\Enums\PermissionEnum;
use App\Features\UnitOwners;
use App\Models\Property;
use App\Models\User;
use Laravel\Pennant\Feature;

/**
 * Sidebar groups for the Owners context. Empty while the property's UnitOwners feature is off, so
 * `StaffNavigation` drops the area. The pages keep their `settings.*` and `finance.*` routes. Items the user has no
 * permission for are left out. See docs/design-system/09-app-shell.md.
 */
class UnitOwnersNavigation
{
    /**
     * @return list<NavGroupData>
     */
    public function groups(Property $property, User $user): array
    {
        if (! Feature::for($property)->active(UnitOwners::class)) {
            return [];
        }

        $managesSettings = $user->can(PermissionEnum::SettingsManage->value);
        $viewsStatements = $user->can(PermissionEnum::OwnerStatementsView->value);

        return [
            new NavGroupData(label: __('Manage'), items: array_values(array_filter([
                $managesSettings ? new NavItemData(
                    title: __('Unit owners'),
                    href: route('settings.unit-owners.index', ['property' => $property->code], absolute: false),
                    icon: 'users',
                    active: request()->routeIs('settings.unit-owners.*') && ! request()->routeIs('settings.unit-owners.configuration'),
                ) : null,
                $viewsStatements ? new NavItemData(
                    title: __('Statements'),
                    href: route('finance.owner-statements.index', ['property' => $property->code], absolute: false),
                    icon: 'file-text',
                    active: request()->routeIs('finance.owner-statements.*'),
                ) : null,
                $viewsStatements ? new NavItemData(
                    title: __('Property costs'),
                    href: route('finance.property-costs.index', ['property' => $property->code], absolute: false),
                    icon: 'receipt',
                    active: request()->routeIs('finance.property-costs.*'),
                ) : null,
            ]))),
            new NavGroupData(label: __('Setup'), items: $managesSettings ? [
                new NavItemData(
                    title: __('Configuration'),
                    href: route('settings.unit-owners.configuration', ['property' => $property->code], absolute: false),
                    icon: 'settings',
                    active: request()->routeIs('settings.unit-owners.configuration'),
                ),
            ] : []),
        ];
    }
}
