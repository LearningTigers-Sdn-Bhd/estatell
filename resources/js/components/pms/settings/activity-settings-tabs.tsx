import { MapIcon, Sailboat, UserRound } from 'lucide-react';
import type { ReactNode } from 'react';
import { TabLinks } from '@/components/pms/tab-links';
import type { TabLink } from '@/components/pms/tab-links';
import { index as activitiesIndex } from '@/routes/settings/activities';
import { index as boatsIndex } from '@/routes/settings/activities/boats';
import { index as guidesIndex } from '@/routes/settings/activities/guides';

/** The Activities settings tabs, for the tab bar and the breadcrumbs. */
export function activitySettingsTabs(): TabLink[] {
    return [
        {
            value: 'activities',
            label: 'Activities',
            icon: MapIcon,
            href: activitiesIndex(),
        },
        {
            value: 'guides',
            label: 'Guides',
            icon: UserRound,
            href: guidesIndex(),
        },
        { value: 'boats', label: 'Boats', icon: Sailboat, href: boatsIndex() },
    ];
}

/** The Activities, Guides and Boats tabs of the Activities settings page. Each tab has its own URL. */
export function ActivitySettingsTabs({
    activeTab,
    children,
}: {
    activeTab: 'activities' | 'guides' | 'boats';
    children: ReactNode;
}) {
    return (
        <TabLinks
            activeTab={activeTab}
            className="flex flex-col gap-4"
            panelWidth="full"
            tabs={activitySettingsTabs()}
        >
            {children}
        </TabLinks>
    );
}
