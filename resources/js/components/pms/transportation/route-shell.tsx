import { Bus, CalendarClock, FileText, Ship } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { PageHeader } from '@/components/pms/page-header';
import { StatusBadge } from '@/components/pms/status-badge';
import { TabLinks, withTabCrumb } from '@/components/pms/tab-links';
import type { TabLink } from '@/components/pms/tab-links';
import { Workspace } from '@/components/pms/workspace';
import { Badge } from '@/components/ui/badge';
import { transportation } from '@/routes/settings';
import { index, schedule, show } from '@/routes/settings/transportation/routes';

type TransportRoute = App.Data.Transportation.TransportRouteData;
type RouteSwitch = App.Data.Transportation.TransportRouteSwitchData;

export type RouteTab = 'details' | 'schedule';

/** The icon of a transport mode, beside its label on badges and filters. */
export function transportModeIcon(mode: App.Enums.TransportMode): LucideIcon {
    return mode === 'boat' ? Ship : Bus;
}

/**
 * The tabs of a route page: Details, and Schedule for a boat route. The tab bar and the breadcrumbs use the same list.
 */
export function routeTabs(
    route: { id: number; mode: App.Enums.TransportMode },
    departureCount?: number,
): TabLink[] {
    const key = { transportRoute: route.id };

    return [
        {
            value: 'details',
            label: 'Details',
            icon: FileText,
            href: show.url(key),
        },
        ...(route.mode === 'boat'
            ? [
                  {
                      value: 'schedule',
                      label:
                          departureCount === undefined
                              ? 'Schedule'
                              : `Schedule (${departureCount})`,
                      title: 'Schedule',
                      icon: CalendarClock,
                      href: schedule.url(key),
                  },
              ]
            : []),
    ];
}

/**
 * Transportation › Routes › {route} › {tab}. The route crumb switches to another route, on the same tab when it has one.
 */
function routeBreadcrumbs(
    props: { route: TransportRoute; routeSwitch: RouteSwitch[] },
    activeTab: RouteTab,
) {
    const { route } = props;

    return withTabCrumb(
        [
            { title: 'Transportation', href: transportation() },
            { title: 'Routes', href: index() },
            {
                title: route.name,
                href: show({ transportRoute: route.id }),
                siblings: {
                    label: 'Routes',
                    items: props.routeSwitch.map((other) => ({
                        title: other.name,
                        href:
                            routeTabs(other).find(
                                (tab) => tab.value === activeTab,
                            )?.href ?? show.url({ transportRoute: other.id }),
                        current: other.id === route.id,
                    })),
                },
            },
        ],
        routeTabs(route, route.departureCount),
        activeTab,
    );
}

/**
 * The page layout of every route tab: the fixed-height shell with the breadcrumbs.
 */
export function routeLayout(
    props: { route: TransportRoute; routeSwitch: RouteSwitch[] },
    activeTab: RouteTab,
) {
    return {
        variant: 'fixed' as const,
        breadcrumbs: routeBreadcrumbs(props, activeTab),
    };
}

/** The heading inset of a section inside the Workspace panel, next to its icon box. */
export const routeHeadingClassName = 'ps-2 pt-2';

/**
 * Header and tab links of a route page, like the room type page. Each tab is its own page and URL. The tab content
 * sits in a fixed-height `Workspace` with no rail: the panel scrolls on its own.
 */
export function RouteShell({
    route,
    activeTab,
    children,
}: {
    route: TransportRoute;
    activeTab: RouteTab;
    children: ReactNode;
}) {
    return (
        <div className="flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto p-4 lg:overflow-hidden">
            <PageHeader
                title={route.name}
                back={{ href: index.url(), label: 'Routes' }}
                badge={
                    <span className="flex flex-wrap gap-1.5">
                        <StatusBadge
                            status={route.modeBadge}
                            icon={transportModeIcon(route.mode)}
                        />
                        {route.directionLabel && (
                            <Badge variant="outline">
                                {route.directionLabel} only
                            </Badge>
                        )}
                        {!route.active && (
                            <Badge variant="outline">Unavailable</Badge>
                        )}
                    </span>
                }
            />
            <TabLinks
                tabs={routeTabs(route, route.departureCount)}
                activeTab={activeTab}
                triggerClassName="md:min-w-0"
                panelWidth="full"
                className="flex flex-col gap-4 lg:min-h-0 lg:flex-1"
                panelClassName="flex flex-col lg:min-h-0 lg:flex-1"
            >
                <Workspace hideAside>{children}</Workspace>
            </TabLinks>
        </div>
    );
}
