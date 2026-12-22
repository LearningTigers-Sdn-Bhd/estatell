import { Head } from '@inertiajs/react';
import { adminMarketTabs } from '@/components/pms/market-calendar/admin-market-tabs';
import { MarketCalendarView } from '@/components/pms/market-calendar/market-calendar-view';
import type { MarketCalendarProps } from '@/components/pms/market-calendar/market-calendar-view';
import type { MarketRoutes } from '@/components/pms/market-calendar/market-routes';
import { TabLinks, withTabCrumb } from '@/components/pms/tab-links';
import { dashboard } from '@/routes/admin';
import { index, sync } from '@/routes/admin/market-calendar';
import calendars from '@/routes/admin/market-calendar/calendars';
import dates from '@/routes/admin/market-calendar/dates';

const routes: MarketRoutes = {
    index: (query) => index.url({ query }),
    sync: () => sync.url(),
    saveCalendar: (id) => (id ? calendars.update(id) : calendars.store()),
    saveDate: (id) => (id ? dates.update(id) : dates.store()),
    destroyCalendar: (id) => calendars.destroy.form(id),
    destroyDate: (id) => dates.destroy.form(id),
};

export default function MarketCalendarIndex(props: MarketCalendarProps) {
    return (
        <div className="flex flex-1 flex-col pt-4">
            <Head title="Holidays and events" />
            <TabLinks
                tabs={adminMarketTabs}
                activeTab="dates"
                panelWidth="full"
                className="[&>:has([role=tablist])]:px-4"
            >
                <MarketCalendarView {...props} routes={routes} />
            </TabLinks>
        </div>
    );
}

MarketCalendarIndex.layout = {
    breadcrumbs: withTabCrumb(
        [
            { title: 'Admin', href: dashboard() },
            { title: 'Holidays and events', href: index() },
        ],
        adminMarketTabs,
        'dates',
    ),
};
