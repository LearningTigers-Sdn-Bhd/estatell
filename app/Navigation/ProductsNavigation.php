<?php

namespace App\Navigation;

use App\Data\Navigation\NavGroupData;
use App\Data\Navigation\NavItemData;
use App\Enums\PermissionEnum;
use App\Features\ExtraBeds;
use App\Features\Facilities;
use App\Features\Transportation;
use App\Models\Property;
use App\Models\User;
use Laravel\Pennant\Feature;

/**
 * Sidebar groups for the Products context: everything staff sell or charge, each with a transaction code. The pages
 * keep their `settings.*` routes. Items the user has no permission for are left out.
 * See docs/design-system/09-app-shell.md.
 */
class ProductsNavigation
{
    /**
     * @return list<NavGroupData>
     */
    public function groups(Property $property, User $user): array
    {
        $managesSettings = $user->can(PermissionEnum::SettingsManage->value);
        $hasFacilities = Feature::for($property)->active(Facilities::class);

        return [
            new NavGroupData(label: __('Rooms'), items: array_values(array_filter([
                $user->can(PermissionEnum::RoomsView->value) ? new NavItemData(
                    title: __('Room types'),
                    href: route('settings.room-types.index', ['property' => $property->code], absolute: false),
                    icon: 'bed',
                    active: request()->routeIs('settings.room-types.*'),
                ) : null,
                $user->can(PermissionEnum::RoomsView->value) ? new NavItemData(
                    title: __('Rooms'),
                    href: route('settings.rooms.index', ['property' => $property->code], absolute: false),
                    icon: 'door-open',
                    active: request()->routeIs('settings.rooms.*', 'settings.room-groups.*'),
                ) : null,
            ]))),
            new NavGroupData(label: __('Rates'), items: $managesSettings ? [
                new NavItemData(
                    title: __('Rate plans'),
                    href: route('settings.rate-plans.index', ['property' => $property->code], absolute: false),
                    icon: 'tag',
                    active: request()->routeIs('settings.rate-plans.*'),
                ),
                new NavItemData(
                    title: __('Room revenue'),
                    href: route('settings.room-revenue.index', ['property' => $property->code], absolute: false),
                    icon: 'bed',
                    active: request()->routeIs('settings.room-revenue.*'),
                ),
                new NavItemData(
                    title: __('Discounts'),
                    href: route('settings.discounts.index', ['property' => $property->code], absolute: false),
                    icon: 'percent',
                    active: request()->routeIs('settings.discounts.*'),
                ),
            ] : []),
            new NavGroupData(label: __('Extras'), items: array_values(array_filter([
                $managesSettings ? new NavItemData(
                    title: __('Charge items'),
                    href: route('settings.charge-items.index', ['property' => $property->code], absolute: false),
                    icon: 'wallet',
                    active: request()->routeIs('settings.charge-items.*'),
                ) : null,
                $managesSettings && Feature::for($property)->active(ExtraBeds::class) ? new NavItemData(
                    title: __('Extra beds'),
                    href: route('settings.extra-beds.index', ['property' => $property->code], absolute: false),
                    icon: 'bed-single',
                    active: request()->routeIs('settings.extra-beds.*'),
                ) : null,
                $managesSettings && $hasFacilities ? new NavItemData(
                    title: __('Facilities'),
                    href: route('settings.facilities.index', ['property' => $property->code], absolute: false),
                    icon: 'tent',
                    active: request()->routeIs('settings.facilities.*'),
                ) : null,
                $managesSettings && $hasFacilities ? new NavItemData(
                    title: __('Activities'),
                    href: route('settings.activities.index', ['property' => $property->code], absolute: false),
                    icon: 'map',
                    active: request()->routeIs('settings.activities.*'),
                ) : null,
                $managesSettings && Transportation::modes($property) !== [] ? new NavItemData(
                    title: __('Transportation'),
                    href: route('settings.transportation', ['property' => $property->code], absolute: false),
                    icon: 'ship',
                    active: request()->routeIs('settings.transportation', 'settings.transportation.*', 'settings.boats', 'settings.boats.*', 'settings.transfers', 'settings.transfers.*'),
                ) : null,
            ]))),
            new NavGroupData(label: __('Billing'), items: $managesSettings ? [
                new NavItemData(
                    title: __('Taxes'),
                    href: route('settings.taxes.index', ['property' => $property->code], absolute: false),
                    icon: 'landmark',
                    active: request()->routeIs('settings.taxes.*'),
                ),
                new NavItemData(
                    title: __('Payment methods'),
                    href: route('settings.payment-methods.index', ['property' => $property->code], absolute: false),
                    icon: 'credit-card',
                    active: request()->routeIs('settings.payment-methods.*'),
                ),
            ] : []),
        ];
    }
}
