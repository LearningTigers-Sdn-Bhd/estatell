import { usePage } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import {
    CalendarRange,
    ListChecks,
    PartyPopper,
    TrendingUp,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { TabLinks } from '@/components/pms/tab-links';
import type { TabLink } from '@/components/pms/tab-links';
import { edit as dynamicRates } from '@/routes/rates/dynamic';
import { index as marketCalendar } from '@/routes/rates/market-calendar';

type Href = NonNullable<InertiaLinkProps['href']>;

/** The shared props that say which features the property has. */
export type RateFeatures = {
    marketCalendarOn: boolean;
    dynamicRatesOn: boolean;
};

/** The tabs of the rates pages, for the tab bar and the breadcrumbs. Bulk edit and dynamic rates are left out for staff who cannot use them, and dynamic rates and holidays and events while the property has the feature off. */
export function rateTabs(
    calendarHref: Href,
    bulkHref: Href,
    canManage: boolean,
    { marketCalendarOn, dynamicRatesOn }: RateFeatures,
): TabLink[] {
    return [
        {
            value: 'calendar',
            label: 'Calendar',
            icon: CalendarRange,
            href: calendarHref,
        },
        ...(canManage
            ? [
                  {
                      value: 'bulk',
                      label: 'Bulk edit',
                      icon: ListChecks,
                      href: bulkHref,
                  },
              ]
            : []),
        ...(canManage && dynamicRatesOn
            ? [
                  {
                      value: 'dynamic',
                      label: 'Dynamic rates',
                      icon: TrendingUp,
                      href: dynamicRates(),
                  },
              ]
            : []),
        ...(marketCalendarOn
            ? [
                  {
                      value: 'market-calendar',
                      label: 'Holidays and events',
                      icon: PartyPopper,
                      href: marketCalendar(),
                  },
              ]
            : []),
    ];
}

/** The tabs of the rates pages: the calendar, bulk edit, dynamic rates, and holidays and events, each with its own URL. */
export function RateTabs({
    activeTab,
    calendarHref,
    bulkHref,
    canManage,
    className,
    contentClassName,
    children,
}: {
    activeTab: 'calendar' | 'bulk' | 'dynamic' | 'market-calendar';
    calendarHref: Href;
    bulkHref: Href;
    canManage: boolean;
    className?: string;
    /** Classes for the content under the tabs. */
    contentClassName?: string;
    children: ReactNode;
}) {
    const features = usePage().props;

    return (
        <TabLinks
            tabs={rateTabs(calendarHref, bulkHref, canManage, features)}
            activeTab={activeTab}
            panelWidth="full"
            panelClassName={contentClassName}
            className={className}
        >
            {children}
        </TabLinks>
    );
}
