import { Head, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import {
    adminTabs,
    adminUrl,
    hotelTabs,
} from '@/components/pms/channels/manager-tabs';
import type {
    AdminManagerTab,
    ManagerTab,
} from '@/components/pms/channels/manager-tabs';
import { EnumSelect } from '@/components/pms/enum-select';
import type { EnumOption } from '@/components/pms/enum-select';
import { PageHeader } from '@/components/pms/page-header';
import { TabLinks, withTabCrumb } from '@/components/pms/tab-links';
import { dashboard } from '@/routes/admin';
import { overview as adminOverview } from '@/routes/admin/channel-manager';
import { overview as hotelOverview } from '@/routes/channel-manager';

/** What every admin Channel Manager page gets: the picked property's code (empty for all) and the choices. */
export type AdminManagerProps = {
    selected: string;
    properties: EnumOption[];
};

/**
 * The frame of the admin Channel Manager pages, laid out like the channel manager's own screens: the menu on the
 * left of one bar and the property picker on its right, then the page with its own toolbar.
 */
export function AdminManagerShell({
    tab,
    selected,
    properties,
    children,
}: AdminManagerProps & { tab: AdminManagerTab; children: ReactNode }) {
    return (
        <>
            <Head title="Channel Manager" />

            <div className="flex min-w-0 flex-1 flex-col gap-4 p-4">
                <TabLinks
                    tabs={adminTabs(selected)}
                    activeTab={tab}
                    panelWidth="full"
                    panelClassName="flex min-w-0 flex-col gap-4 pt-4"
                    trailing={
                        <div className="ms-auto shrink-0 ps-4">
                            <EnumSelect
                                options={properties}
                                value={selected}
                                onValueChange={(code) =>
                                    router.visit(adminUrl(tab, code))
                                }
                                allLabel="All properties"
                                aria-label="Property"
                                className="w-56"
                            />
                        </div>
                    }
                >
                    {children}
                </TabLinks>
            </div>
        </>
    );
}

/** The frame of the hotel's Channel Manager pages. */
export function HotelManagerShell({
    tab,
    children,
}: {
    tab: ManagerTab;
    children: ReactNode;
}) {
    return (
        <>
            <Head title="Channel Manager" />

            <div className="flex min-w-0 flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title="Channel Manager"
                    description="What your channels are told, and the bookings they send. The estatell team looks after the connections."
                />
                <TabLinks
                    tabs={hotelTabs()}
                    activeTab={tab}
                    panelWidth="full"
                    panelClassName="flex min-w-0 flex-col gap-4"
                >
                    {children}
                </TabLinks>
            </div>
        </>
    );
}

export function adminManagerLayout(tab: AdminManagerTab) {
    return ({ selected }: Pick<AdminManagerProps, 'selected'>) => ({
        breadcrumbs: withTabCrumb(
            [
                { title: 'Admin', href: dashboard() },
                { title: 'Channel Manager', href: adminOverview() },
            ],
            adminTabs(selected),
            tab,
        ),
    });
}

export function hotelManagerLayout(tab: ManagerTab) {
    return () => ({
        breadcrumbs: withTabCrumb(
            [{ title: 'Channel Manager', href: hotelOverview.url() }],
            hotelTabs(),
            tab,
        ),
    });
}
