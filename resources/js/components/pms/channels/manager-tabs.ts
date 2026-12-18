import {
    CalendarRange,
    Cable,
    History,
    LayoutDashboard,
    Luggage,
} from 'lucide-react';
import type { TabLink } from '@/components/pms/tab-links';
import * as admin from '@/routes/admin/channel-manager';
import * as hotel from '@/routes/channel-manager';

export type ManagerTab =
    | 'overview'
    | 'inventory'
    | 'bookings'
    | 'channels'
    | 'activity';

const TABS = [
    { value: 'overview', label: 'Overview', icon: LayoutDashboard },
    { value: 'inventory', label: 'Inventory', icon: CalendarRange },
    { value: 'bookings', label: 'Bookings', icon: Luggage },
    { value: 'channels', label: 'Channels', icon: Cable },
    { value: 'activity', label: 'Activity', icon: History },
] as const;

/** The hotel's Channel Manager tabs. */
export function hotelTabs(): TabLink[] {
    return TABS.map((tab) => ({ ...tab, href: hotel[tab.value].url() }));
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
    tab: ManagerTab,
    property: string,
    query: Record<string, string> = {},
): string {
    return admin[tab].url({
        query: { ...(property ? { property } : {}), ...query },
    });
}
