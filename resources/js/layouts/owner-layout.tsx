import { usePage } from '@inertiajs/react';
import { AppContent } from '@/components/app-content';
import { AppNavbar } from '@/components/app-navbar';
import { AppShell } from '@/components/app-shell';
import { DemoBanner } from '@/components/demo-banner';
import { NavMain } from '@/components/nav-main';
import { OwnerPropertySwitcher } from '@/components/pms/owner/owner-property-switcher';
import { PortalBreadcrumbHeader } from '@/components/portal-breadcrumb-header';
import {
    Sidebar,
    SidebarContent,
    SidebarHeader,
} from '@/components/ui/sidebar';
import { toNavItem } from '@/lib/navigation';
import { cn } from '@/lib/utils';
import { index } from '@/routes/owner';
import type { AppLayoutProps } from '@/types';

type OwnerSharedProps = {
    ownerNavigation: App.Data.Navigation.NavItemData[];
    ownerProperty: App.Data.UnitOwners.OwnerSwitcherData | null;
    ownerSwitcher: App.Data.UnitOwners.OwnerSwitcherData[] | null;
};

export default function OwnerLayout({
    children,
    breadcrumbs,
    variant = 'default',
}: AppLayoutProps) {
    const { ownerNavigation, ownerProperty, ownerSwitcher } =
        usePage<OwnerSharedProps>().props;
    const items = ownerNavigation.map(toNavItem);
    const active = items.find((item) => item.isActive);

    return (
        <AppShell variant="sidebar">
            <div className="flex h-svh w-full flex-col overflow-hidden overscroll-none">
                <DemoBanner />
                <AppNavbar
                    identity="app"
                    surface="sidebar"
                    palette={false}
                    logoHref={index().url}
                />
                <PortalBreadcrumbHeader
                    breadcrumbs={breadcrumbs ?? (active ? [active] : [])}
                />
                <div className="flex min-h-0 flex-1">
                    <Sidebar
                        collapsible="icon"
                        variant="sidebar"
                        className="top-24 bottom-0 h-auto"
                    >
                        {ownerProperty && (
                            <SidebarHeader>
                                <OwnerPropertySwitcher
                                    property={ownerProperty}
                                    otherProperties={ownerSwitcher ?? []}
                                />
                            </SidebarHeader>
                        )}
                        <SidebarContent className="overscroll-none">
                            <NavMain label="Menu" items={items} />
                        </SidebarContent>
                    </Sidebar>
                    <AppContent
                        variant="sidebar"
                        className={cn(
                            'min-h-0 min-w-0 gap-6 overscroll-none p-4',
                            variant === 'fixed'
                                ? 'overflow-hidden'
                                : 'overflow-x-clip overflow-y-auto',
                        )}
                    >
                        {children}
                    </AppContent>
                </div>
            </div>
        </AppShell>
    );
}
