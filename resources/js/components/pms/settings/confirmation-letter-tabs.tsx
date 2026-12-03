import { FileText, TableProperties } from 'lucide-react';
import { withTabCrumb } from '@/components/pms/tab-links';
import type { TabLink } from '@/components/pms/tab-links';
import { edit as settingsEdit } from '@/routes/settings';
import { layout, letters } from '@/routes/settings/confirmation-letter';

export type ConfirmationLetterTab = 'layout' | 'letters';

/** The tabs of Settings › Confirmation letter. */
export function confirmationLetterTabs(): TabLink[] {
    return [
        {
            value: 'layout',
            label: 'Layout',
            icon: TableProperties,
            href: layout(),
        },
        { value: 'letters', label: 'Letters', icon: FileText, href: letters() },
    ];
}

/** Settings › Confirmation letter › {tab}. */
export function confirmationLetterBreadcrumbs(
    activeTab: ConfirmationLetterTab,
) {
    return withTabCrumb(
        [
            { title: 'Settings', href: settingsEdit() },
            { title: 'Confirmation letter', href: layout() },
        ],
        confirmationLetterTabs(),
        activeTab,
    );
}
