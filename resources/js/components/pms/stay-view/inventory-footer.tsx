import { BedDouble, BedSingle, Building2 } from 'lucide-react';
import { Progress } from '@/components/ui/progress';
import { cn } from '@/lib/utils';
import type { TimelineLayout } from './row-label';
import type { InventoryDay, InventoryKind } from './summarize-inventory';

/** A small bar with a track that shows on the grid's muted backgrounds, where the default muted track vanishes. */
const BAR_CLASS =
    'gap-0 [&_[data-slot=progress-track]]:h-1.5 [&_[data-slot=progress-track]]:bg-foreground/15';

/** The label of the footer: what its cells count. */
export function InventoryFooterLabel() {
    return (
        <span className="text-xs font-semibold tracking-wide text-grid-header-foreground uppercase">
            Available / Occupancy
        </span>
    );
}

/** One date of the footer: the percent occupied as a bar, and the rooms or beds still free of the total. */
export function InventoryFooterCell({
    day,
    compact = false,
}: {
    day: InventoryDay | undefined;
    /** Compact layout: the bar fills the narrower night, with a small gap on each side. */
    compact?: boolean;
}) {
    if (!day) {
        return null;
    }

    return (
        <div
            title={`${day.available} available of ${day.total}, ${day.occupied} occupied, ${day.blocked} blocked`}
            className={cn(
                'flex h-full flex-col items-center justify-center gap-0.5 pb-2 text-xs tabular-nums',
                compact && 'px-1.5',
            )}
        >
            <Progress
                value={day.occupancy}
                aria-label={`Occupancy ${day.occupancy}%`}
                className={cn(BAR_CLASS, compact ? 'w-full' : 'w-10')}
            />
            <span className="text-sm font-semibold">{day.occupancy}%</span>
            <span className="text-grid-muted-foreground">
                {day.available}/{day.total}
            </span>
        </div>
    );
}

/** How a split row shows a night: a bar and one line, two lines for narrow nights, or only the percent. */
export type InventoryRowStyle = 'line' | 'stacked' | 'percent';

const ROW_HEIGHTS: Record<InventoryRowStyle, number> = {
    line: 40,
    stacked: 40,
    percent: 28,
};

/** The height of the occupancy rows together, in pixels. */
export function inventoryHeight(
    kinds: InventoryKind[],
    style: InventoryRowStyle,
    /** One short row: only the percent. */
    slim = false,
): number {
    if (slim) {
        return ROW_HEIGHTS.percent;
    }

    return kinds.length === 1 ? 64 : kinds.length * ROW_HEIGHTS[style];
}

const KINDS = {
    all: { label: 'All units', unit: ['unit', 'units'], icon: Building2 },
    room: { label: 'Private rooms', unit: ['room', 'rooms'], icon: BedDouble },
    bed: { label: 'Shared dorms', unit: ['bed', 'beds'], icon: BedSingle },
} as const;

/**
 * The labels of the occupancy rows: one label, or All units, Private rooms and Shared dorms with how many units,
 * rooms or beds each counts.
 */
export function InventoryLabels({
    kinds,
    layout,
    slim = false,
}: {
    kinds: InventoryKind[];
    /** Compact hides the counts under `lg`, where its label column is narrower. The group Timeline keeps them. */
    layout: TimelineLayout;
    slim?: boolean;
}) {
    if (slim) {
        return (
            <span className="truncate text-xs font-semibold tracking-wide text-grid-header-foreground uppercase">
                Occupancy
            </span>
        );
    }

    if (kinds.length === 1) {
        return <InventoryFooterLabel />;
    }

    return (
        <div className="-mx-3 flex h-full min-w-0 flex-1 flex-col divide-y divide-grid-line">
            {kinds.map(({ kind, count }) => {
                const { label, unit, icon: Icon } = KINDS[kind];

                return (
                    <div
                        key={kind}
                        className="flex min-h-0 flex-1 items-center gap-2 px-3"
                    >
                        <Icon
                            aria-hidden
                            className="size-4 shrink-0 text-grid-muted-foreground"
                        />
                        <span className="truncate text-xs font-semibold tracking-wide text-grid-header-foreground uppercase">
                            {label}
                        </span>
                        <span
                            className={cn(
                                'ml-auto truncate text-xs text-grid-muted-foreground tabular-nums',
                                layout === 'compact' && 'max-lg:hidden',
                            )}
                        >
                            {count} {count === 1 ? unit[0] : unit[1]}
                        </span>
                    </div>
                );
            })}
        </div>
    );
}

/** One date of the occupancy rows, stacked in the same order as the labels. */
export function InventoryCells({
    kinds,
    date,
    style,
    compact = false,
    slim = false,
}: {
    kinds: InventoryKind[];
    date: string;
    style: InventoryRowStyle;
    /** Compact layout, for the property with one row. */
    compact?: boolean;
    /** One short row: only the percent. */
    slim?: boolean;
}) {
    if (slim) {
        return (
            <div className="flex h-full flex-col">
                <InventoryKindCell
                    day={kinds[0].byDate.get(date)}
                    style="percent"
                />
            </div>
        );
    }

    if (kinds.length === 1) {
        return (
            <InventoryFooterCell
                day={kinds[0].byDate.get(date)}
                compact={compact}
            />
        );
    }

    return (
        <div className="flex h-full flex-col divide-y divide-grid-line">
            {kinds.map(({ kind, count, byDate }) => (
                <InventoryKindCell
                    key={kind}
                    day={count === 0 ? undefined : byDate.get(date)}
                    style={style}
                />
            ))}
        </div>
    );
}

/** One date of one occupancy row. A dash when the filters hide every room or bed of that kind. */
function InventoryKindCell({
    day,
    style,
}: {
    day: InventoryDay | undefined;
    style: InventoryRowStyle;
}) {
    if (!day) {
        return (
            <div className="flex min-h-0 flex-1 items-center justify-center text-xs text-grid-muted-foreground">
                –
            </div>
        );
    }

    const free = `${day.available}/${day.total}`;

    return (
        <div
            title={`${day.available} available of ${day.total}, ${day.occupied} occupied, ${day.blocked} blocked`}
            className="flex min-h-0 flex-1 flex-col items-center justify-center gap-1 overflow-hidden text-xs whitespace-nowrap tabular-nums"
        >
            {style === 'line' && (
                <Progress
                    value={day.occupancy}
                    aria-label={`Occupancy ${day.occupancy}%`}
                    className={cn(BAR_CLASS, 'w-10')}
                />
            )}
            {style === 'stacked' ? (
                <span className="flex flex-col items-center leading-tight">
                    <span className="font-semibold">{day.occupancy}%</span>
                    <span className="text-grid-muted-foreground">{free}</span>
                </span>
            ) : (
                <span>
                    <span className="font-semibold">{day.occupancy}%</span>
                    {style === 'line' ? (
                        <span className="text-grid-muted-foreground">
                            {' '}
                            ({free})
                        </span>
                    ) : (
                        <span className="sr-only">, {free} available</span>
                    )}
                </span>
            )}
        </div>
    );
}
