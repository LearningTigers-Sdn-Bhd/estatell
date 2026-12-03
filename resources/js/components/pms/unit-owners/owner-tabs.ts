import { Settings2, Users } from 'lucide-react';
import { withTabCrumb } from '@/components/pms/tab-links';
import { profile } from '@/routes/settings';
import { configuration, index } from '@/routes/settings/unit-owners';

export function ownerTabs() {
    return [
        { value: 'owners', label: 'Owners', icon: Users, href: index() },
        {
            value: 'configuration',
            label: 'Configuration',
            icon: Settings2,
            href: configuration(),
        },
    ];
}

export function ownerBreadcrumbs(tab: 'owners' | 'configuration') {
    return withTabCrumb(
        [
            { title: 'Settings', href: profile() },
            { title: 'Unit owners', href: index() },
        ],
        ownerTabs(),
        tab,
    );
}
