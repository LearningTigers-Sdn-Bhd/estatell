import { Head } from '@inertiajs/react';
import { MarketCalendarView } from '@/components/pms/market-calendar/market-calendar-view';
import type {
    HotelStateProps,
    MarketCalendarProps,
} from '@/components/pms/market-calendar/market-calendar-view';
import type { MarketRoutes } from '@/components/pms/market-calendar/market-routes';
import { RateTabs, rateTabs } from '@/components/pms/rate-calendar/rate-tabs';
import type { RateFeatures } from '@/components/pms/rate-calendar/rate-tabs';
import { withTabCrumb } from '@/components/pms/tab-links';
import { calendar } from '@/routes/rates';
import { bulk } from '@/routes/rates/calendar';
import { index } from '@/routes/rates/market-calendar';
import calendars from '@/routes/rates/market-calendar/calendars';
import dates from '@/routes/rates/market-calendar/dates';

const routes: MarketRoutes = {
    index: (query) => index.url(undefined, { query }),
    saveCalendar: (id) =>
        id ? calendars.update({ marketCalendar: id }) : calendars.store(),
    saveDate: (id) => (id ? dates.update({ marketDate: id }) : dates.store()),
    showCalendar: (id) => calendars.shown.url({ marketCalendar: id }),
    destroyCalendar: (id) => calendars.destroy.form({ marketCalendar: id }),
    destroyDate: (id) => dates.destroy.form({ marketDate: id }),
};

export default function PropertyMarketCalendar({
    canManage,
    ...props
}: MarketCalendarProps & HotelStateProps & { canManage: boolean }) {
    return (
        <div className="flex flex-1 flex-col pt-4">
            <Head title="Holidays and events" />
            <RateTabs
                activeTab="market-calendar"
                calendarHref={calendar()}
                bulkHref={bulk()}
                canManage={canManage}
                className="[&>:has([role=tablist])]:px-4"
            >
                <MarketCalendarView
                    {...props}
                    routes={routes}
                    forProperty
                    canManage={canManage}
                />
            </RateTabs>
        </div>
    );
}

PropertyMarketCalendar.layout = (
    props: RateFeatures & { canManage: boolean },
) => ({
    breadcrumbs: withTabCrumb(
        [{ title: 'Rate calendar', href: calendar() }],
        rateTabs(calendar(), bulk(), props.canManage, props),
        'market-calendar',
    ),
});
