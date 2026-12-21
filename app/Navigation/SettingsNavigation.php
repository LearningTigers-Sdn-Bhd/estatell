<?php

namespace App\Navigation;

use App\Data\Navigation\NavGroupData;
use App\Data\Navigation\NavItemData;
use App\Enums\PermissionEnum;
use App\Features\AiAssistant;
use App\Features\BookingEngine;
use App\Features\ChannelManager;
use App\Features\Concierge;
use App\Features\DoorLocks;
use App\Features\Kiosks;
use App\Features\UnitOwners;
use App\Models\Property;
use App\Models\User;
use Laravel\Pennant\Feature;

/**
 * Sidebar groups for the Settings context. Products and the Finance setup pages have their own contexts, though their
 * routes stay `settings.*`. Items the user has no permission for are left out.
 * See docs/design-system/09-app-shell.md.
 */
class SettingsNavigation
{
    /**
     * @return list<NavGroupData>
     */
    public function groups(Property $property, User $user): array
    {
        $managesSettings = $user->can(PermissionEnum::SettingsManage->value);

        return [
            new NavGroupData(label: __('Property'), items: array_values(array_filter([
                $managesSettings ? new NavItemData(
                    title: __('Details'),
                    href: route('settings.profile', ['property' => $property->code], absolute: false),
                    icon: 'building',
                    active: request()->routeIs('settings.profile', 'settings.business', 'settings.photos', 'settings.edit', 'settings.operations', 'settings.support', 'settings.age-groups', 'settings.meal-periods'),
                ) : null,
                $managesSettings && Feature::for($property)->active(UnitOwners::class) ? new NavItemData(
                    title: __('Unit owners'),
                    href: route('settings.unit-owners.index', ['property' => $property->code], absolute: false),
                    icon: 'users',
                    active: request()->routeIs('settings.unit-owners.*'),
                ) : null,
            ]))),
            new NavGroupData(label: __('Guest experience'), items: array_values(array_filter([
                $managesSettings && Feature::for($property)->active(Concierge::class) ? new NavItemData(
                    title: __('Concierge'),
                    href: route('settings.concierge.index', ['property' => $property->code], absolute: false),
                    icon: 'concierge-bell',
                    active: request()->routeIs('settings.concierge.*'),
                ) : null,
                $managesSettings ? new NavItemData(
                    title: __('Emails'),
                    href: route('settings.emails.index', ['property' => $property->code], absolute: false),
                    icon: 'mail',
                    active: request()->routeIs('settings.emails.*'),
                ) : null,
            ]))),
            new NavGroupData(label: __('Documents'), items: $managesSettings ? [
                new NavItemData(
                    title: __('Print configuration'),
                    href: route('settings.printing.general', ['property' => $property->code], absolute: false),
                    icon: 'printer',
                    active: request()->routeIs('settings.printing.*'),
                ),
                new NavItemData(
                    title: __('Registration card'),
                    href: route('settings.registration-card.general', ['property' => $property->code], absolute: false),
                    icon: 'id-card',
                    active: request()->routeIs('settings.registration-card.*'),
                ),
                new NavItemData(
                    title: __('Booking summary'),
                    href: route('settings.booking-summary.general', ['property' => $property->code], absolute: false),
                    icon: 'file-text',
                    active: request()->routeIs('settings.booking-summary.*'),
                ),
                new NavItemData(
                    title: __('Confirmation letter'),
                    href: route('settings.confirmation-letter.layout', ['property' => $property->code], absolute: false),
                    icon: 'file-check',
                    active: request()->routeIs('settings.confirmation-letter.*'),
                ),
                new NavItemData(
                    title: __('Invoices'),
                    href: route('settings.invoices.edit', ['property' => $property->code], absolute: false),
                    icon: 'receipt',
                    active: request()->routeIs('settings.invoices.*'),
                ),
            ] : []),
            new NavGroupData(label: __('Distribution'), items: array_values(array_filter([
                $user->can(PermissionEnum::ChannelView->value) && Feature::for($property)->active(ChannelManager::class) ? new NavItemData(
                    title: __('Channel Manager'),
                    href: route('channel-manager.overview', ['property' => $property->code], absolute: false),
                    icon: 'cable',
                    active: request()->routeIs('channel-manager.*'),
                ) : null,
                $user->can(PermissionEnum::BookingWebsiteManage->value) && Feature::for($property)->active(BookingEngine::class) ? new NavItemData(
                    title: __('Booking website'),
                    href: route('settings.booking-website.general', ['property' => $property->code], absolute: false),
                    icon: 'globe',
                    active: request()->routeIs('settings.booking-website.*'),
                ) : null,
                $managesSettings ? new NavItemData(
                    title: __('Booking sources'),
                    href: route('settings.booking-sources.index', ['property' => $property->code], absolute: false),
                    icon: 'ticket',
                    active: request()->routeIs('settings.booking-sources.*'),
                ) : null,
                $managesSettings ? new NavItemData(
                    title: __('Market segments'),
                    href: route('settings.market-segments.index', ['property' => $property->code], absolute: false),
                    icon: 'chart-pie',
                    active: request()->routeIs('settings.market-segments.*'),
                ) : null,
            ]))),
            new NavGroupData(label: __('Team'), items: array_values(array_filter([
                $user->can(PermissionEnum::StaffView->value) ? new NavItemData(
                    title: __('Staff'),
                    href: route('settings.staff.index', ['property' => $property->code], absolute: false),
                    icon: 'users',
                    active: request()->routeIs('settings.staff.*'),
                ) : null,
                $user->can(PermissionEnum::RolesManage->value) ? new NavItemData(
                    title: __('Roles'),
                    href: route('settings.roles.index', ['property' => $property->code], absolute: false),
                    icon: 'shield',
                    active: request()->routeIs('settings.roles.*'),
                ) : null,
            ]))),
            new NavGroupData(label: __('Integrations'), items: array_values(array_filter([
                $managesSettings && Feature::for($property)->active(DoorLocks::class) ? new NavItemData(
                    title: __('Door locks'),
                    href: route('settings.door-locks.edit', ['property' => $property->code], absolute: false),
                    icon: 'lock',
                    active: request()->routeIs('settings.door-locks.*', 'settings.keyport.*'),
                ) : null,
                $managesSettings && Feature::for($property)->active(Kiosks::class) ? new NavItemData(
                    title: __('Kiosks'),
                    href: route('settings.kiosks.index', ['property' => $property->code], absolute: false),
                    icon: 'tablet',
                    active: request()->routeIs('settings.kiosks.*'),
                ) : null,
                $managesSettings && Feature::for($property)->active(AiAssistant::class) ? new NavItemData(
                    title: __('AI assistant'),
                    href: route('settings.ai-assistant.index', ['property' => $property->code], absolute: false),
                    icon: 'bot',
                    active: request()->routeIs('settings.ai-assistant.*'),
                ) : null,
            ]))),
            new NavGroupData(label: __('System'), items: $user->can(PermissionEnum::NotificationManage->value) ? [
                new NavItemData(
                    title: __('Notifications'),
                    href: route('settings.notifications.index', ['property' => $property->code], absolute: false),
                    icon: 'bell',
                    active: request()->routeIs('settings.notifications.*'),
                ),
            ] : []),
        ];
    }
}
