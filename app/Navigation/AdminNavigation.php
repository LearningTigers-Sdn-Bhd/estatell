<?php

namespace App\Navigation;

use App\Data\Navigation\NavGroupData;
use App\Data\Navigation\NavItemData;
use App\Enums\ContactEnquiryStatus;
use App\Enums\PropertyStatus;
use App\Models\ContactEnquiry;
use App\Models\Property;

/**
 * Sidebar groups for the platform admin layout. Horizon (external) shows in the sidebar footer.
 * See docs/design-system/09-app-shell.md.
 */
class AdminNavigation
{
    /**
     * @return list<NavGroupData>
     */
    public function groups(): array
    {
        return [
            new NavGroupData(label: __('Overview'), items: [
                new NavItemData(title: __('Dashboard'), href: route('admin.dashboard', absolute: false), icon: 'layout-grid'),
            ]),
            new NavGroupData(label: __('Business'), items: [
                new NavItemData(title: __('Properties'), href: route('admin.properties.index', absolute: false), icon: 'building', badge: $this->waitingForApproval()),
                new NavItemData(title: __('Partners'), href: route('admin.partners.index', absolute: false), icon: 'handshake'),
                new NavItemData(title: __('Commissions'), href: route('admin.commissions.index', absolute: false), icon: 'percent', active: request()->routeIs('admin.commissions.*')),
                new NavItemData(title: __('Enquiries'), href: route('admin.enquiries.index', absolute: false), icon: 'inbox', badge: $this->newEnquiries(), active: request()->routeIs('admin.enquiries.*')),
                new NavItemData(title: __('Property groups'), href: route('admin.property-groups.index', absolute: false), icon: 'network', active: request()->routeIs('admin.property-groups.*')),
            ]),
            new NavGroupData(label: __('Content'), items: [
                new NavItemData(title: __('Amenities'), href: route('admin.amenities.index', absolute: false), icon: 'sparkles', active: request()->routeIs('admin.amenities.*')),
                new NavItemData(title: __('Nearby places'), href: route('admin.nearby-places.index', absolute: false), icon: 'map-pin', active: request()->routeIs('admin.nearby-places.*')),
                new NavItemData(title: __('Holidays and events'), href: route('admin.market-calendar.index', absolute: false), icon: 'calendar-range', active: request()->routeIs('admin.market-calendar.*')),
                new NavItemData(title: __('Blog'), href: route('admin.blog.index', absolute: false), icon: 'newspaper', active: request()->routeIs('admin.blog.*')),
                new NavItemData(title: __('Website templates'), href: route('admin.site-templates.index', absolute: false), icon: 'layout-template', active: request()->routeIs('admin.site-templates.*')),
                new NavItemData(title: __('AI templates'), href: route('admin.ai-templates.index', absolute: false), icon: 'bot', active: request()->routeIs('admin.ai-templates.*')),
            ]),
            new NavGroupData(label: __('Integrations'), items: [
                new NavItemData(title: __('Channel Manager'), href: route('admin.channel-manager.overview', absolute: false), icon: 'cable', active: request()->routeIs('admin.channel-manager.*')),
                new NavItemData(title: __('OTA list'), href: route('admin.channels.index', absolute: false), icon: 'waypoints', active: request()->routeIs('admin.channels.*')),
                new NavItemData(title: __('Webhooks'), href: route('admin.webhooks.index', absolute: false), icon: 'webhook', active: request()->routeIs('admin.webhooks.*')),
            ]),
            new NavGroupData(label: __('System'), items: [
                new NavItemData(title: __('Settings'), href: route('admin.settings.edit', absolute: false), icon: 'settings', active: request()->routeIs('admin.settings.*')),
                new NavItemData(title: __('Mail log'), href: route('admin.mail-events.index', absolute: false), icon: 'mail', active: request()->routeIs('admin.mail-events.*')),
                new NavItemData(title: __('Sign-in log'), href: route('admin.sign-in-events.index', absolute: false), icon: 'shield', active: request()->routeIs('admin.sign-in-events.*')),
                new NavItemData(title: __('Horizon'), href: route('horizon.index', absolute: false), icon: 'activity', external: true),
            ]),
        ];
    }

    /**
     * How many enquiries are still New, or null when none are.
     */
    private function newEnquiries(): ?int
    {
        return ContactEnquiry::query()->where('status', ContactEnquiryStatus::New)->count() ?: null;
    }

    /**
     * How many properties wait for a go-live decision, or null when none do.
     */
    private function waitingForApproval(): ?int
    {
        return Property::query()->where('status', PropertyStatus::PendingApproval)->count() ?: null;
    }
}
