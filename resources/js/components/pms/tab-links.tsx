import { Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useRef } from 'react';
import type { KeyboardEvent, ReactNode } from 'react';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

export type TabLink = {
    value: string;
    label: ReactNode;
    icon: LucideIcon;
    href: NonNullable<InertiaLinkProps['href']>;
    /** The tab's name in the breadcrumbs, when `label` is not plain text (a count or a badge). */
    title?: string;
    /** A menu button inside the tab, after its label, for example ⋮. It sits beside the link, over its end padding. */
    menu?: ReactNode;
};

/** The plain name of a tab, for the breadcrumbs. */
export function tabTitle(tab: TabLink): string {
    return tab.title ?? (typeof tab.label === 'string' ? tab.label : tab.value);
}

/**
 * Adds the open tab as the last crumb, with a switch menu of the other tabs. Pages call it in their `layout` so
 * the crumb is there on the first paint. Leaves the crumbs as they are when there is only one tab. When the tab has
 * the same name as the crumb before it (Boats › Boats), that crumb gets the menu instead of a repeated crumb.
 */
export function withTabCrumb(
    breadcrumbs: BreadcrumbItem[],
    tabs: TabLink[],
    activeTab: string,
): BreadcrumbItem[] {
    const active = tabs.find((tab) => tab.value === activeTab);

    if (!active || tabs.length < 2) {
        return breadcrumbs;
    }

    const title = tabTitle(active);
    const siblings = {
        label: 'Tabs',
        items: tabs.map((tab) => ({
            title: tabTitle(tab),
            href: tab.href,
            current: tab.value === activeTab,
        })),
    };
    const last = breadcrumbs.at(-1);

    if (last?.title === title) {
        return [...breadcrumbs.slice(0, -1), { ...last, siblings }];
    }

    return [...breadcrumbs, { title, href: active.href, siblings }];
}

type Props = {
    tabs: TabLink[];
    activeTab: string;
    className?: string;
    /** Extra classes for each tab, for example `md:min-w-0` to size tabs to their label on every screen. */
    triggerClassName?: string;
    /** `full` drops the 80% panel width, for a tab with a side-by-side preview. */
    panelWidth?: 'default' | 'full';
    /** Extra classes for the tab panel, for example to make it a flex column that fills the page. */
    panelClassName?: string;
    /** Controls after the tabs, outside the scrolling row, for example a button that adds a tab. */
    trailing?: ReactNode;
    /** Content of the active tab. */
    children: ReactNode;
};

/**
 * Keeps the arrow keys of a tab's menu from also moving the focus between the tabs: React events of an open menu bubble
 * to the tab list. Other keys pass, so Escape still closes the menu.
 */
function keepMenuKeys(event: KeyboardEvent) {
    if (event.key.startsWith('Arrow') || ['Home', 'End'].includes(event.key)) {
        event.stopPropagation();
    }
}

/**
 * Page tabs where each tab is a link to its own URL, so the open tab survives a refresh and can be shared.
 * The server sends only the open tab's data. Used by the Detail and Settings archetypes.
 * When the tabs do not fit, the row scrolls sideways on its own, with no scrollbar, and the page stays still.
 */
export function TabLinks({
    tabs,
    activeTab,
    className,
    triggerClassName,
    panelWidth = 'default',
    panelClassName,
    trailing,
    children,
}: Props) {
    const rowRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const row = rowRef.current;
        const active = row?.querySelector<HTMLElement>('[data-active]');

        if (row && active) {
            row.scrollLeft +=
                active.getBoundingClientRect().left -
                row.getBoundingClientRect().left -
                (row.clientWidth - active.offsetWidth) / 2;
        }
    }, [activeTab]);

    return (
        <Tabs value={activeTab} className={cn('min-w-0', className)}>
            <div className="flex w-full max-w-full min-w-0 shrink-0 items-center gap-1">
                <div
                    ref={rowRef}
                    className="relative -mb-1.5 no-scrollbar max-w-full min-w-0 shrink overflow-x-auto pb-1.5"
                >
                    <TabsList variant="line">
                        {tabs.map((tab) => {
                            const trigger = (
                                <TabsTrigger
                                    key={tab.value}
                                    value={tab.value}
                                    className={cn(
                                        'flex-none md:min-w-28',
                                        tab.menu && 'pr-8',
                                        triggerClassName,
                                    )}
                                    nativeButton={false}
                                    render={
                                        <Link
                                            href={tab.href}
                                            preserveScroll
                                            preserveState
                                            prefetch
                                        />
                                    }
                                >
                                    <tab.icon aria-hidden />
                                    {tab.label}
                                </TabsTrigger>
                            );

                            return tab.menu ? (
                                <div
                                    key={tab.value}
                                    role="presentation"
                                    className="relative flex h-full flex-none items-center"
                                >
                                    {trigger}
                                    <div
                                        role="presentation"
                                        className="absolute inset-y-0 right-1 flex items-center"
                                        onKeyDown={keepMenuKeys}
                                    >
                                        {tab.menu}
                                    </div>
                                </div>
                            ) : (
                                trigger
                            );
                        })}
                    </TabsList>
                </div>
                {trailing}
            </div>
            <div
                role="tabpanel"
                className={cn(
                    panelWidth === 'full' ? 'w-full' : 'w-full md:w-4/5',
                    panelClassName,
                )}
            >
                {children}
            </div>
        </Tabs>
    );
}
