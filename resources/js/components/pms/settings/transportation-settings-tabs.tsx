import { usePage } from '@inertiajs/react';
import { Bus, CalendarClock, Route, Ticket, Users } from 'lucide-react';
import type { ReactNode } from 'react';
import { TabLinks } from '@/components/pms/tab-links';
import type { TabLink } from '@/components/pms/tab-links';
import { index as boatSchedulesIndex } from '@/routes/settings/transportation/boat-schedules';
import { index as crewIndex } from '@/routes/settings/transportation/crew';
import { index as faresIndex } from '@/routes/settings/transportation/fares';
import { index as routesIndex } from '@/routes/settings/transportation/routes';
import { index as vehiclesIndex } from '@/routes/settings/transportation/vehicles';

export type TransportationTab =
    | 'routes'
    | 'boat-schedules'
    | 'fares'
    | 'vehicles'
    | 'crew';

/**
 * The Settings › Transportation tabs: Routes (each boat route has its Schedule), Boat schedules (every boat route's
 * departures, only while the property uses boats), Fares, Vehicles and Crew. For the tab bar and the breadcrumbs.
 */
export function transportationSettingsTabs(boats = true): TabLink[] {
    return [
        { value: 'routes', label: 'Routes', icon: Route, href: routesIndex() },
        ...(boats
            ? [
                  {
                      value: 'boat-schedules',
                      label: 'Boat schedules',
                      icon: CalendarClock,
                      href: boatSchedulesIndex(),
                  },
              ]
            : []),
        { value: 'fares', label: 'Fares', icon: Ticket, href: faresIndex() },
        {
            value: 'vehicles',
            label: 'Vehicles',
            icon: Bus,
            href: vehiclesIndex(),
        },
        { value: 'crew', label: 'Crew', icon: Users, href: crewIndex() },
    ];
}

/** The tab bar of Settings › Transportation. Each tab has its own URL. */
export function TransportationSettingsTabs({
    activeTab,
    children,
}: {
    activeTab: TransportationTab;
    children: ReactNode;
}) {
    const { transportModes } = usePage().props;

    return (
        <TabLinks
            activeTab={activeTab}
            className="flex flex-col gap-4"
            panelWidth="full"
            tabs={transportationSettingsTabs(
                transportModes?.includes('boat') ?? true,
            )}
        >
            {children}
        </TabLinks>
    );
}
