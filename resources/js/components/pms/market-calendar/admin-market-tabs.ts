import { CalendarRange, History } from 'lucide-react';
import type { TabLink } from '@/components/pms/tab-links';
import { history, index } from '@/routes/admin/market-calendar';

/** The tabs of the admin page, for the tab bar and the breadcrumbs. */
export const adminMarketTabs: TabLink[] = [
    { value: 'dates', label: 'Dates', icon: CalendarRange, href: index() },
    { value: 'history', label: 'History', icon: History, href: history() },
];
