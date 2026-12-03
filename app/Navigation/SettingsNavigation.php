<?php

namespace App\Navigation;

use App\Data\Navigation\NavGroupData;
use App\Data\Navigation\NavItemData;
use App\Enums\PermissionEnum;
use App\Features\AccountingIntegration;
use App\Features\AiAssistant;
use App\Features\BookingEngine;
use App\Features\Concierge;
use App\Features\DoorLocks;
use App\Features\EInvoicing;
use App\Features\Facilities;
use App\Features\Kiosks;
use App\Features\Transportation;
use App\Features\UnitOwners;
use App\Models\Property;
use App\Models\User;
use App\Services\Notifications\GuestEmailText;
use Laravel\Pennant\Feature;

/**
 * Sidebar groups for the Settings context. Items the user has no permission for are left out.
 * See docs/design-system/09-app-shell.md.
 */
class SettingsNavigation
{
    /**
     * @return list<NavGroupData>
     */
    public function groups(Property $property, User $user): array
    {
        return [
            new NavGroupData(label: __('Property'), items: array_values(array_filter([
                $user->can(PermissionEnum::SettingsManage->value) ? new NavItemData(
                    title: __('Details'),
                    href: route('settings.profile', ['property' => $property->code], absolute: false),
                    icon: 'building',
                    active: request()->routeIs('settings.profile', 'settings.business', 'settings.photos', 'settings.edit', 'settings.operations', 'settings.support', 'settings.age-groups', 'settings.meal-periods'),
                ) : null,
                $user->can(PermissionEnum::SettingsManage->value) && Feature::for($property)->active(AccountingIntegration::class) ? new NavItemData(
                    title: __('Accounting'),
                    href: route('settings.accounting.edit', ['property' => $property->code], absolute: false),
                    icon: 'calculator',
                    active: request()->routeIs('settings.accounting.*'),
                ) : null,
                $user->can(PermissionEnum::SettingsManage->value) && Feature::for($property)->active(DoorLocks::class) ? new NavItemData(
                    title: __('Door locks'),
                    href: route('settings.door-locks.edit', ['property' => $property->code], absolute: false),
                    icon: 'lock',
                    active: request()->routeIs('settings.door-locks.*', 'settings.keyport.*'),
                ) : null,
                $user->can(PermissionEnum::SettingsManage->value) && Feature::for($property)->active(UnitOwners::class) ? new NavItemData(
                    title: __('Unit owners'),
                    href: route('settings.unit-owners.index', ['property' => $property->code], absolute: false),
                    icon: 'users',
                    active: request()->routeIs('settings.unit-owners.*'),
                ) : null,
                $user->can(PermissionEnum::SettingsManage->value) && Feature::for($property)->active(Kiosks::class) ? new NavItemData(
                    title: __('Kiosks'),
                    href: route('settings.kiosks.index', ['property' => $property->code], absolute: false),
                    icon: 'tablet',
                    active: request()->routeIs('settings.kiosks.*'),
                ) : null,
                $user->can(PermissionEnum::SettingsManage->value) && Feature::for($property)->active(Concierge::class) ? new NavItemData(
                    title: __('Concierge'),
                    href: route('settings.concierge.index', ['property' => $property->code], absolute: false),
                    icon: 'concierge-bell',
                    active: request()->routeIs('settings.concierge.*'),
                ) : null,
                $user->can(PermissionEnum::BookingWebsiteManage->value) && Feature::for($property)->active(BookingEngine::class) ? new NavItemData(
                    title: __('Booking website'),
                    href: route('settings.booking-website.general', ['property' => $property->code], absolute: false),
                    icon: 'globe',
                    active: request()->routeIs('settings.booking-website.*'),
                ) : null,
                $user->can(PermissionEnum::SettingsManage->value) ? new NavItemData(
                    title: __('Booking sources'),
                    href: route('settings.booking-sources.index', ['property' => $property->code], absolute: false),
                    icon: 'ticket',
                    active: request()->routeIs('settings.booking-sources.*'),
                ) : null,
                $user->can(PermissionEnum::SettingsManage->value) ? new NavItemData(
                    title: __('Market segments'),
                    href: route('settings.market-segments.index', ['property' => $property->code], absolute: false),
                    icon: 'chart-pie',
                    active: request()->routeIs('settings.market-segments.*'),
                ) : null,
                $user->can(PermissionEnum::SettingsManage->value) && Transportation::modes($property) !== [] ? new NavItemData(
                    title: __('Transportation'),
                    href: route('settings.transportation', ['property' => $property->code], absolute: false),
                    icon: 'ship',
                    active: request()->routeIs('settings.transportation', 'settings.transportation.*', 'settings.boats', 'settings.boats.*', 'settings.transfers', 'settings.transfers.*'),
                ) : null,
                $user->can(PermissionEnum::SettingsManage->value) && Feature::for($property)->active(Facilities::class) ? new NavItemData(
                    title: __('Facilities'),
                    href: route('settings.facilities.index', ['property' => $property->code], absolute: false),
                    icon: 'tent',
                    active: request()->routeIs('settings.facilities.*'),
                ) : null,
                $user->can(PermissionEnum::SettingsManage->value) && Feature::for($property)->active(Facilities::class) ? new NavItemData(
                    title: __('Activities'),
                    href: route('settings.activities.index', ['property' => $property->code], absolute: false),
                    icon: 'map',
                    active: request()->routeIs('settings.activities.*'),
                ) : null,
                $user->can(PermissionEnum::SettingsManage->value) && Feature::for($property)->active(AiAssistant::class) ? new NavItemData(
                    title: __('AI assistant'),
                    href: route('settings.ai-assistant.index', ['property' => $property->code], absolute: false),
                    icon: 'bot',
                    active: request()->routeIs('settings.ai-assistant.*'),
                ) : null,
            ]))),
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
            new NavGroupData(label: __('Rates'), items: array_filter([
                $user->can(PermissionEnum::SettingsManage->value) ? new NavItemData(
                    title: __('Rate plans'),
                    href: route('settings.rate-plans.index', ['property' => $property->code], absolute: false),
                    icon: 'tag',
                    active: request()->routeIs('settings.rate-plans.*'),
                ) : null,
            ])),
            new NavGroupData(label: __('Billing setup'), items: array_values(array_filter([
                $user->can(PermissionEnum::SettingsManage->value) ? new NavItemData(
                    title: __('Taxes'),
                    href: route('settings.taxes.index', ['property' => $property->code], absolute: false),
                    icon: 'landmark',
                    active: request()->routeIs('settings.taxes.*'),
                ) : null,
                $user->can(PermissionEnum::SettingsManage->value) ? new NavItemData(
                    title: __('Charge items'),
                    href: route('settings.charge-items.index', ['property' => $property->code], absolute: false),
                    icon: 'wallet',
                    active: request()->routeIs('settings.charge-items.*'),
                ) : null,
                $user->can(PermissionEnum::SettingsManage->value) ? new NavItemData(
                    title: __('Payment methods'),
                    href: route('settings.payment-methods.index', ['property' => $property->code], absolute: false),
                    icon: 'credit-card',
                    active: request()->routeIs('settings.payment-methods.*'),
                ) : null,
                $user->can(PermissionEnum::SettingsManage->value) ? new NavItemData(
                    title: __('Room revenue'),
                    href: route('settings.room-revenue.index', ['property' => $property->code], absolute: false),
                    icon: 'bed',
                    active: request()->routeIs('settings.room-revenue.*'),
                ) : null,
                $user->can(PermissionEnum::SettingsManage->value) ? new NavItemData(
                    title: __('Discounts'),
                    href: route('settings.discounts.index', ['property' => $property->code], absolute: false),
                    icon: 'percent',
                    active: request()->routeIs('settings.discounts.*'),
                ) : null,
                $user->can(PermissionEnum::SettingsManage->value) ? new NavItemData(
                    title: __('Agent payments'),
                    href: route('settings.agent-payments.edit', ['property' => $property->code], absolute: false),
                    icon: 'credit-card',
                    active: request()->routeIs('settings.agent-payments.*'),
                ) : null,
                $user->can(PermissionEnum::SettingsManage->value) ? new NavItemData(
                    title: __('Bank accounts'),
                    href: route('settings.bank-accounts.index', ['property' => $property->code], absolute: false),
                    icon: 'banknote',
                    active: request()->routeIs('settings.bank-accounts.*'),
                ) : null,
                $user->can(PermissionEnum::SettingsManage->value) && Feature::for($property)->active(EInvoicing::class) ? new NavItemData(
                    title: __('E-Invoice'),
                    href: route('settings.e-invoice.general', ['property' => $property->code], absolute: false),
                    icon: 'file-text',
                    active: request()->routeIs('settings.e-invoice.*'),
                ) : null,
            ]))),
            new NavGroupData(label: __('Documents'), items: $user->can(PermissionEnum::SettingsManage->value) ? [
                new NavItemData(
                    title: __('Print design'),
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
            new NavGroupData(label: __('System'), items: array_values(array_filter([
                $user->can(PermissionEnum::NotificationManage->value) ? new NavItemData(
                    title: __('Notifications'),
                    href: route('settings.notifications.index', ['property' => $property->code], absolute: false),
                    icon: 'bell',
                    active: request()->routeIs('settings.notifications.*'),
                ) : null,
                $user->can(PermissionEnum::SettingsManage->value) && app(GuestEmailText::class)->available($property) !== [] ? new NavItemData(
                    title: __('Emails'),
                    href: route('settings.emails.index', ['property' => $property->code], absolute: false),
                    icon: 'mail',
                    active: request()->routeIs('settings.emails.*'),
                ) : null,
            ]))),
        ];
    }
}
