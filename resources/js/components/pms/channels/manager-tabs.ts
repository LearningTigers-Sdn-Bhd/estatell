import {
    CalendarRange,
    Cable,
    History,
    LayoutDashboard,
    Luggage,
    Star,
} from 'lucide-react';
import type { TabLink } from '@/components/pms/tab-links';
import * as admin from '@/routes/admin/channel-manager';
import * as hotel from '@/routes/channel-manager';

export type ManagerTab =
    | 'overview'
    | 'inventory'
    | 'bookings'
    | 'channels'
    | 'activity'
    | 'reviews';

/** The estatell team's tabs: the hotel's, without Reviews. */
export type AdminManagerTab = Exclude<ManagerTab, 'reviews'>;

const TABS = [
    { value: 'overview', label: 'Overview', icon: LayoutDashboard },
    { value: 'inventory', label: 'Inventory', icon: CalendarRange },
    { value: 'bookings', label: 'Bookings', icon: Luggage },
    { value: 'channels', label: 'Channels', icon: Cable },
    { value: 'activity', label: 'Activity', icon: History },
] as const;

/** The hotel's Channel Manager tabs, with Reviews (OTA guest reviews and replies) after Bookings. */
export function hotelTabs(): TabLink[] {
    const tabs: TabLink[] = TABS.map((tab) => ({
        ...tab,
        href: hotel[tab.value].url(),
    }));

    tabs.splice(3, 0, {
        value: 'reviews',
        label: 'Reviews',
        icon: Star,
        href: hotel.reviews.url(),
    });

    return tabs;
}

/** The estatell team's tabs, named as the channel manager names its menu. The picked property goes along. */
export function adminTabs(property: string): TabLink[] {
    return TABS.map((tab) => ({
        ...tab,
        label: tab.value === 'overview' ? 'Dashboard' : tab.label,
        href: adminUrl(tab.value, property),
    }));
}

export function adminUrl(
    tab: AdminManagerTab,
    property: string,
    query: Record<string, string> = {},
): string {
    return admin[tab].url({
        query: { ...(property ? { property } : {}), ...query },
    });
}
