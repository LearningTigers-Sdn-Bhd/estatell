import { AppNavbar } from '@/components/app-navbar';
import { AppRail } from '@/components/app-rail';
import { DemoBanner } from '@/components/demo-banner';
import { ImpersonationBanner } from '@/components/impersonation-banner';
import { DoorCardWatcher } from '@/components/pms/door-card-watcher';
import { StaffWorkspaceHeader } from '@/components/staff-workspace-header';
import { cn } from '@/lib/utils';
import type { AppLayoutProps } from '@/types';

/**
 * The staff shell: the impersonation and demo banners across the top, then the full-height area rail on the left
 * (from `lg` up) and, on the right, the navbar, the breadcrumb row and the scrolling content.
 * `fullScreen` hides the rail, the navbar and the breadcrumb row but keeps them mounted, so ⌘K still works. The
 * bell is out of reach until full screen ends. The banners always show. See docs/design-system/09-app-shell.md.
 */
export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
    variant = 'default',
    fullScreen = false,
}: AppLayoutProps) {
    return (
        <div
            data-staff-shell
            className="flex h-svh w-full flex-col overflow-hidden overscroll-none"
        >
            <ImpersonationBanner />
            <DemoBanner />
            <DoorCardWatcher />
            <div className="flex min-h-0 flex-1">
                <div className={cn('hidden', !fullScreen && 'lg:flex')}>
                    <AppRail />
                </div>
                <div className="flex min-w-0 flex-1 flex-col">
                    <div className={fullScreen ? 'hidden' : 'contents'}>
                        <AppNavbar surface="sidebar" menu="areas" />
                        <StaffWorkspaceHeader breadcrumbs={breadcrumbs} />
                    </div>
                    <main
                        className={cn(
                            'relative flex min-h-0 w-full min-w-0 flex-1 flex-col overscroll-none bg-background',
                            variant === 'fixed'
                                ? 'overflow-hidden'
                                : 'overflow-x-clip overflow-y-auto',
                        )}
                    >
                        {children}
                    </main>
                </div>
            </div>
        </div>
    );
}
