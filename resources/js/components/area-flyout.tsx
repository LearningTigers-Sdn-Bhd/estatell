import { Link } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';
import { Fragment, useState } from 'react';
import type { RefObject } from 'react';
import { buttonVariants } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { toNavItem } from '@/lib/navigation';
import { isRailPress, opensInPlace } from '@/lib/rail';
import { cn } from '@/lib/utils';
import type { NavItem } from '@/types';

export type FlyoutArea = {
    key: string;
    label: string;
    icon?: string | null;
    groups: App.Data.Navigation.NavGroupData[];
};

function FlyoutItem({
    item,
    onPick,
    onVisit,
    onNightAudit,
}: {
    item: NavItem;
    onPick: () => void;
    onVisit?: () => void;
    onNightAudit: () => void;
}) {
    const { isCurrentUrl } = useCurrentUrl();
    const isCurrent = item.isActive || isCurrentUrl(item.href);
    const className = cn(
        buttonVariants({ variant: 'ghost' }),
        'w-full justify-start font-normal',
        isCurrent &&
            'bg-primary/10 font-medium text-primary hover:bg-primary/10',
    );
    const content = (
        <>
            {item.icon && <item.icon aria-hidden />}
            <span className="truncate">{item.title}</span>
        </>
    );

    if (item.action === 'night-audit') {
        return (
            <button
                type="button"
                className={className}
                onClick={() => {
                    onPick();
                    onNightAudit();
                }}
            >
                {content}
            </button>
        );
    }

    if (item.external) {
        const href = typeof item.href === 'string' ? item.href : item.href.url;

        return (
            <a
                href={href}
                target="_blank"
                rel="noopener noreferrer"
                className={className}
                onClick={onPick}
            >
                {content}
                <ExternalLink
                    aria-hidden
                    className="ml-auto text-muted-foreground"
                />
            </a>
        );
    }

    return (
        <Link
            href={item.href}
            prefetch
            className={className}
            aria-current={isCurrent ? 'page' : undefined}
            onClick={(event) => {
                onPick();

                if (opensInPlace(event)) {
                    onVisit?.();
                }
            }}
        >
            {content}
            {item.badge ? (
                <span className="ml-auto rounded-full bg-primary px-1.5 text-xs text-primary-foreground tabular-nums">
                    {item.badge}
                    <span className="sr-only"> waiting</span>
                </span>
            ) : null}
        </Link>
    );
}

/**
 * The groups of one staff area, split by dividers with their small labels kept for long menus. Shared by the
 * `AreaFlyout` and the mobile `MobileAreaSheet`. Run Night Audit calls `onNightAudit` after `onPick`, so the container
 * closes before the audit sheet opens.
 */
export function AreaMenu({
    area,
    onPick,
    onVisit,
    onNightAudit,
}: {
    area: FlyoutArea;
    onPick: () => void;
    /** Called after `onPick` when a link opens its page in this tab. */
    onVisit?: () => void;
    onNightAudit: () => void;
}) {
    return (
        <nav
            aria-label={area.label}
            className="flex min-h-0 flex-1 flex-col gap-2 overflow-y-auto overscroll-none p-2 pb-8"
        >
            {area.groups.map((group, index) => (
                <Fragment key={group.label}>
                    {index > 0 && <Separator />}
                    <div className="flex flex-col gap-0.5">
                        <span className="px-2.5 pt-1 pb-0.5 text-xs font-medium text-muted-foreground">
                            {group.label}
                        </span>
                        {group.items.map((item) => (
                            <FlyoutItem
                                key={item.title}
                                item={toNavItem(item)}
                                onPick={onPick}
                                onVisit={onVisit}
                                onNightAudit={onNightAudit}
                            />
                        ))}
                    </div>
                </Fragment>
            ))}
        </nav>
    );
}

/**
 * The menu of one staff area, opened from the `AppRail`. It covers the content right of the rail at full height and
 * dims it. It closes on a pick, ✕, Esc
 * or a click outside; a click on the rail is left to the rail, which switches the area or closes the flyout.
 * See docs/design-system/09-app-shell.md.
 */
export function AreaFlyout({
    area,
    railRef,
    onClose,
    onOpenChangeComplete,
    onVisit,
    onNightAudit,
}: {
    area: FlyoutArea | null;
    railRef: RefObject<HTMLElement | null>;
    onClose: () => void;
    /** Called when the open or close transition ends. */
    onOpenChangeComplete?: (open: boolean) => void;
    /** Called when a menu link starts a page visit in this tab, after `onClose`. */
    onVisit?: () => void;
    /** Run Night Audit was picked; the flyout has already asked to close. */
    onNightAudit: () => void;
}) {
    // The last area stays on screen while the flyout slides out, so it does not go blank when `area` turns null.
    const [shownArea, setShownArea] = useState(area);

    if (area !== null && area !== shownArea) {
        setShownArea(area);
    }

    return (
        <Sheet
            open={area !== null}
            modal="trap-focus"
            onOpenChangeComplete={onOpenChangeComplete}
            onOpenChange={(open, details) => {
                if (open) {
                    return;
                }

                if (
                    isRailPress(
                        details.reason,
                        details.event.target,
                        railRef.current,
                    )
                ) {
                    return;
                }

                onClose();
            }}
        >
            <SheetContent
                side="left"
                className="gap-0 data-[side=left]:left-(--rail-width) data-[side=left]:w-72"
                overlayClassName="left-(--rail-width) supports-backdrop-filter:backdrop-blur-none"
            >
                <SheetHeader className="border-b">
                    <SheetTitle>{shownArea?.label}</SheetTitle>
                </SheetHeader>
                {shownArea && (
                    <AreaMenu
                        area={shownArea}
                        onPick={onClose}
                        onVisit={onVisit}
                        onNightAudit={onNightAudit}
                    />
                )}
            </SheetContent>
        </Sheet>
    );
}
