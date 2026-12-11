import { usePage } from '@inertiajs/react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import type { BreadcrumbItem } from '@/types';

/**
 * The breadcrumb row under the staff navbar. The first crumb is the active area's name as plain text (the rail opens
 * its menu), then the page's own crumbs. Hidden on a phone held sideways (`short`), to leave its height to the page. See docs/design-system/09-app-shell.md.
 */
export function StaffWorkspaceHeader({
    breadcrumbs,
}: {
    breadcrumbs: BreadcrumbItem[];
}) {
    const { navigation } = usePage().props;
    const area = navigation
        ? (navigation.contexts.find(
              (context) => context.key === navigation.active,
          ) ?? navigation.contexts[0])
        : undefined;

    return (
        <div className="flex h-10 shrink-0 items-center border-b border-sidebar-border bg-sidebar px-4 text-sidebar-foreground short:hidden">
            <Breadcrumbs breadcrumbs={breadcrumbs} lead={area?.label} />
        </div>
    );
}
