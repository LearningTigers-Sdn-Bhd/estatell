<?php

namespace App\Navigation;

use App\Data\Navigation\NavGroupData;
use App\Data\Navigation\NavItemData;
use App\Enums\FacilityKind;
use App\Enums\PermissionEnum;
use App\Enums\PropertyStatus;
use App\Enums\TransportMode;
use App\Features\AiAssistant;
use App\Features\ChannelManager;
use App\Features\ExtraBeds;
use App\Features\Facilities;
use App\Features\Transportation;
use App\Models\Property;
use App\Models\User;
use Laravel\Pennant\Feature;

/**
 * Sidebar groups for the Front desk context. Items the user has no permission for are left out.
 * See docs/design-system/09-app-shell.md.
 */
class FrontDeskNavigation
{
    /**
     * @return list<NavGroupData>
     */
    public function groups(Property $property, User $user): array
    {
        return [
            new NavGroupData(label: __('Overview'), items: array_values(array_filter([
                new NavItemData(
                    title: __('Dashboard'),
                    href: route('dashboard', ['property' => $property->code], absolute: false),
                    icon: 'layout-grid',
                    active: request()->routeIs('dashboard'),
                ),
                $user->can(PermissionEnum::FrontDeskView->value) ? new NavItemData(
                    title: __('Timeline View'),
                    href: route('front-desk.timeline', ['property' => $property->code], absolute: false),
                    icon: 'chart-gantt',
                    active: request()->routeIs('front-desk.timeline'),
                ) : null,
                $user->can(PermissionEnum::FrontDeskView->value) ? new NavItemData(
                    title: __('Room View'),
                    href: route('front-desk.rooms', ['property' => $property->code], absolute: false),
                    icon: 'door-open',
                    active: request()->routeIs('front-desk.rooms'),
                ) : null,
                $user->can(PermissionEnum::FrontDeskView->value) && Feature::for($property)->active(Facilities::class) && $property->facilities()->where('kind', FacilityKind::Activity)->exists() ? new NavItemData(
                    title: __('Activity Calendar'),
                    href: route('activities.index', ['property' => $property->code], absolute: false),
                    icon: 'calendar-range',
                    active: request()->routeIs('activities.*'),
                ) : null,
            ]))),
            new NavGroupData(label: __('Reservations'), items: array_values(array_filter([
                $user->can(PermissionEnum::ReservationsView->value) ? new NavItemData(
                    title: __('All reservations'),
                    href: route('reservations.index', ['property' => $property->code], absolute: false),
                    icon: 'calendar-check',
                    active: request()->routeIs('reservations.*'),
                ) : null,
                $user->can(PermissionEnum::EventsView->value) && Feature::for($property)->active(Facilities::class) ? new NavItemData(
                    title: __('All non-room reservations'),
                    href: route('events.index', ['property' => $property->code], absolute: false),
                    icon: 'calendar-heart',
                    active: request()->routeIs('events.*'),
                ) : null,
                $user->can(PermissionEnum::ReservationsView->value) && Transportation::allows($property, TransportMode::Boat) ? new NavItemData(
                    title: __('Boat Trips'),
                    href: route('boats.index', ['property' => $property->code], absolute: false),
                    icon: 'ship',
                    active: request()->routeIs('boats.*'),
                ) : null,
                $user->can(PermissionEnum::ReservationsView->value) && Transportation::allows($property, TransportMode::Road) ? new NavItemData(
                    title: __('Transfers'),
                    href: route('transfers.index', ['property' => $property->code], absolute: false),
                    icon: 'bus',
                    active: request()->routeIs('transfers.*'),
                ) : null,
            ]))),
            new NavGroupData(label: __('Guest Services'), items: array_values(array_filter([
                $user->can(PermissionEnum::GuestsView->value) ? new NavItemData(
                    title: __('Guests'),
                    href: route('guests.index', ['property' => $property->code], absolute: false),
                    icon: 'users',
                    active: request()->routeIs('guests.*'),
                ) : null,
                $user->can(PermissionEnum::GuestRequestsView->value) ? new NavItemData(
                    title: __('Requests'),
                    href: route('guest-requests.index', ['property' => $property->code], absolute: false),
                    icon: 'concierge-bell',
                    active: request()->routeIs('guest-requests.*'),
                ) : null,
                $user->can(PermissionEnum::FrontDeskView->value) && (Feature::for($property)->active(AiAssistant::class) || Feature::for($property)->active(ChannelManager::class)) ? new NavItemData(
                    title: __('Chat handovers'),
                    href: route(Feature::for($property)->active(AiAssistant::class) ? 'ai-chats.index' : 'ai-chats.ota.index', ['property' => $property->code], absolute: false),
                    icon: 'bot',
                    active: request()->routeIs('ai-chats.*'),
                ) : null,
            ]))),
            new NavGroupData(label: __('Rooms'), items: array_values(array_filter([
                $user->can(PermissionEnum::RoomsBlock->value) ? new NavItemData(
                    title: __('Room blocks'),
                    href: route('front-desk.room-blocks.index', ['property' => $property->code], absolute: false),
                    icon: 'ban',
                    active: request()->routeIs('front-desk.room-blocks.*'),
                ) : null,
                $user->can(PermissionEnum::FrontDeskView->value) && Feature::for($property)->active(ExtraBeds::class) ? new NavItemData(
                    title: __('Extra beds'),
                    href: route('front-desk.extra-beds', ['property' => $property->code], absolute: false),
                    icon: 'bed-single',
                    active: request()->routeIs('front-desk.extra-beds'),
                ) : null,
                $user->can(PermissionEnum::HousekeepingView->value) ? new NavItemData(
                    title: __('Housekeeping'),
                    href: route('housekeeping.index', ['property' => $property->code], absolute: false),
                    icon: 'spray-can',
                    active: request()->routeIs('housekeeping.*'),
                ) : null,
                $user->can(PermissionEnum::ReportsView->value) ? new NavItemData(
                    title: __('House status'),
                    href: route('reports.house-status', ['property' => $property->code], absolute: false),
                    icon: 'layout-grid',
                    active: request()->routeIs('reports.house-status'),
                ) : null,
            ]))),
            new NavGroupData(label: __('Operations'), items: array_values(array_filter([
                $user->can(PermissionEnum::RatesView->value) ? new NavItemData(
                    title: __('Rate calendar'),
                    href: route('rates.calendar', ['property' => $property->code], absolute: false),
                    icon: 'calendar-range',
                    active: request()->routeIs('rates.*'),
                ) : null,
                $property->status === PropertyStatus::Live && $user->can(PermissionEnum::NightAuditRun->value) ? new NavItemData(
                    title: __('Run Night Audit'),
                    href: route('night-audit.show', ['property' => $property->code], absolute: false),
                    icon: 'moon',
                    action: 'night-audit',
                ) : null,
            ]))),
        ];
    }
}
