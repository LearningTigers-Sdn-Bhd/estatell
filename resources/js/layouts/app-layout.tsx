import { usePage } from '@inertiajs/react';
import { useChannelRemovalToasts } from '@/hooks/use-channel-removal-toasts';
import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';
import type { BreadcrumbItem, PageLayoutVariant } from '@/types';
import { setUrlDefaults } from '@/wayfinder';

export default function AppLayout({
    breadcrumbs = [],
    variant = 'default',
    fullScreen = false,
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    variant?: PageLayoutVariant;
    fullScreen?: boolean;
    children: React.ReactNode;
}) {
    const { property } = usePage().props;

    // The result of an archive that waited for the channel manager, as a toast.
    useChannelRemovalToasts();

    // Mirrors URL::defaults in EnsurePropertyAccess, so property routes need no code.
    // Set during render so the sidebar and page below already see it.
    setUrlDefaults({ property: property?.code });

    return (
        <AppLayoutTemplate
            breadcrumbs={breadcrumbs}
            variant={variant}
            fullScreen={fullScreen}
        >
            {children}
        </AppLayoutTemplate>
    );
}
