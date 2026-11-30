import { Bus, Route, Ship, Ticket, Users } from 'lucide-react';
import type { ReactNode } from 'react';
import { TabLinks } from '@/components/pms/tab-links';
import type { TabLink } from '@/components/pms/tab-links';
import { index as departuresIndex } from '@/routes/settings/boats/departures';
import { index as faresIndex } from '@/routes/settings/boats/fares';
import { index as routesIndex } from '@/routes/settings/transfers/routes';
import { index as crewIndex } from '@/routes/settings/transportation/crew';
import { index as vehiclesIndex } from '@/routes/settings/transportation/vehicles';

export type TransportationTab =
    | 'routes'
    | 'departures'
    | 'fares'
    | 'vehicles'
    | 'crew';

type Mode = App.Enums.TransportMode;

/**
 * The Settings › Transportation tabs for the modes the property uses: Routes for road, Departures and Fares for boats,
 * then the shared Vehicles and Crew. For the tab bar and the breadcrumbs.
 */
export function transportationSettingsTabs(modes: Mode[]): TabLink[] {
    return [
        ...(modes.includes('road')
            ? [
                  {
                      value: 'routes',
                      label: 'Routes',
                      icon: Route,
                      href: routesIndex(),
                  },
              ]
            : []),
        ...(modes.includes('boat')
            ? [
                  {
                      value: 'departures',
                      label: 'Departures',
                      icon: Ship,
                      href: departuresIndex(),
                  },
                  {
                      value: 'fares',
                      label: 'Fares',
                      icon: Ticket,
                      href: faresIndex(),
                  },
              ]
            : []),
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
    modes,
    children,
}: {
    activeTab: TransportationTab;
    modes: Mode[];
    children: ReactNode;
}) {
    return (
        <TabLinks
            activeTab={activeTab}
            className="flex flex-col gap-4"
            panelWidth="full"
            tabs={transportationSettingsTabs(modes)}
        >
            {children}
        </TabLinks>
    );
}
