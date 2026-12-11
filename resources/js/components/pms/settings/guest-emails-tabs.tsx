import { Mail, Settings2 } from 'lucide-react';
import type { ReactNode } from 'react';
import { PageHeader } from '@/components/pms/page-header';
import { SendingHealth } from '@/components/pms/settings/sending-health';
import { TabLinks, withTabCrumb } from '@/components/pms/tab-links';
import type { TabLink } from '@/components/pms/tab-links';
import { Workspace } from '@/components/pms/workspace';
import { general, index } from '@/routes/settings/emails';

export type GuestEmailsTab = 'emails' | 'general';

/**
 * The tabs of Settings › Emails. Emails is left out while the property has no email to edit, so General is the
 * only page.
 */
export function guestEmailsTabs(hasEmailsTab = true): TabLink[] {
    const tabs: TabLink[] = [
        { value: 'emails', label: 'Emails', icon: Mail, href: index() },
        {
            value: 'general',
            label: 'General',
            icon: Settings2,
            href: general(),
        },
    ];

    return hasEmailsTab ? tabs : tabs.filter((tab) => tab.value !== 'emails');
}

/** Settings › Emails › {tab}. */
export function guestEmailsBreadcrumbs(
    activeTab: GuestEmailsTab,
    hasEmailsTab = true,
) {
    return withTabCrumb(
        [
            {
                title: 'Emails',
                href: hasEmailsTab ? index() : general(),
            },
        ],
        guestEmailsTabs(hasEmailsTab),
        activeTab,
    );
}

/**
 * The header and tab bar of Settings › Emails. Each tab is its own page and URL, in a fixed-height `Workspace` with
 * Sending health in the rail on every tab. Each page sets the layout `variant: 'fixed'`. See docs/38-guest-emails/02-emails.md#settings--emails.
 */
export function GuestEmailsShell({
    activeTab,
    hasEmailsTab = true,
    health,
    children,
}: {
    activeTab: GuestEmailsTab;
    hasEmailsTab?: boolean;
    health: App.Data.Notifications.SendingHealthData;
    children: ReactNode;
}) {
    return (
        <div className="flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto p-4 lg:overflow-hidden">
            <PageHeader
                title="Emails"
                description="The emails your property sends to guests: their wording, who they come from and where replies go."
            />
            <TabLinks
                tabs={guestEmailsTabs(hasEmailsTab)}
                activeTab={activeTab}
                panelWidth="full"
                className="flex flex-col gap-4 lg:min-h-0 lg:flex-1"
                panelClassName="flex flex-col lg:min-h-0 lg:flex-1"
            >
                <Workspace
                    asideLabel="Sending health"
                    aside={<SendingHealth health={health} />}
                >
                    {children}
                </Workspace>
            </TabLinks>
        </div>
    );
}
