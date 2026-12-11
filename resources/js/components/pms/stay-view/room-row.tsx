import {
    BellOff,
    ChevronDown,
    ChevronRight,
    CircleCheck,
    ShieldCheck,
    SprayCan,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';
import { cellText } from './cell-values';
import type { CellValue, NightCount } from './cell-values';
import type { RowFold } from './fold-rows';
import type { LaneRow, TimelineRow } from './group-rows';
import { foldDetail, roomLabelText } from './row-label';
import type { RowLabelText, TimelineLayout } from './row-label';

type Room = App.Data.StayView.RoomRowData;

export const HOUSEKEEPING: Record<
    App.Enums.HousekeepingStatus,
    { icon: LucideIcon; label: string; className: string }
> = {
    clean: { icon: CircleCheck, label: 'Clean', className: 'text-success' },
    inspected: {
        icon: ShieldCheck,
        label: 'Inspected',
        className: 'text-info',
    },
    dirty: { icon: SprayCan, label: 'Dirty', className: 'text-warning' },
};

type LabelOptions = {
    layout: TimelineLayout;
    groupBy: App.Enums.StayViewGrouping;
    /** Whether the housekeeping and do-not-disturb icons show. */
    showStatus: boolean;
};

/**
 * A row label's name and muted detail: the detail under the name in Normal, beside it in Compact. In Compact the
 * detail is cut short first, so the name always shows.
 */
export function LabelText({
    text,
    layout,
    indent = false,
    count,
}: {
    text: RowLabelText;
    layout: TimelineLayout;
    indent?: boolean;
    /** The (n) after the name of a folding row. */
    count?: number;
}) {
    const name = (
        <>
            {text.title}
            {count !== undefined && (
                <span
                    className={cn(
                        'text-grid-muted-foreground tabular-nums',
                        // The group Timeline (Normal) keeps its wider label column on a phone.
                        layout === 'compact' && 'max-md:hidden',
                    )}
                >
                    {' '}
                    ({count})
                </span>
            )}
        </>
    );

    if (layout === 'compact') {
        return (
            <span
                className={cn(
                    'flex min-w-0 flex-1 items-baseline gap-2',
                    indent && 'pl-3',
                )}
            >
                <span className="max-w-full shrink-0 truncate text-sm">
                    {name}
                </span>
                {text.detail !== null && (
                    <span className="min-w-0 truncate text-xs text-grid-muted-foreground">
                        {text.detail}
                    </span>
                )}
            </span>
        );
    }

    return (
        <span className="flex min-w-0 flex-1 flex-col">
            <span className={cn('truncate text-sm', indent && 'pl-3')}>
                {name}
            </span>
            {text.detail !== null && (
                <span
                    className={cn(
                        'truncate text-xs text-grid-muted-foreground',
                        indent && 'pl-3',
                    )}
                >
                    {text.detail}
                </span>
            )}
        </span>
    );
}

/** The label of a room or bed row: its name, its type and the housekeeping status with a text alternative. */
export function RoomLabel({
    room,
    layout,
    groupBy,
    showStatus,
}: { room: Room } & LabelOptions) {
    return (
        <div className="flex min-w-0 items-center gap-2">
            <LabelText
                text={roomLabelText(room, groupBy, layout)}
                layout={layout}
                indent={room.bedId !== null}
            />
            {showStatus && <RoomStatusIcons room={room} />}
        </div>
    );
}

/** Do not disturb, when set, and the housekeeping status, each with a text alternative. */
function RoomStatusIcons({ room }: { room: Room }) {
    const status = HOUSEKEEPING[room.housekeepingStatus];
    const Icon = status.icon;

    return (
        <>
            {room.doNotDisturb && (
                <BellOff
                    aria-label="Do not disturb"
                    className="size-3.5 shrink-0 text-grid-muted-foreground"
                />
            )}
            <Icon
                aria-label={status.label}
                className={cn('size-4 shrink-0', status.className)}
            />
        </>
    );
}

/**
 * The label of a bed of an open dorm under its first bed: only the bed name, on the right under the first bed's,
 * and its status.
 */
export function BedOnlyLabel({
    room,
    showStatus,
}: {
    room: Room;
    showStatus: boolean;
}) {
    return (
        <div className="flex min-w-0 items-center justify-end gap-2">
            <span className="truncate text-sm text-grid-muted-foreground">
                {room.label}
            </span>
            {showStatus && <RoomStatusIcons room={room} />}
        </div>
    );
}

/**
 * The label of a row of an unassigned lane: the room type and, on the first row, how many units wait for a room.
 * The lane is not a room, so it has no housekeeping status.
 */
export function LaneLabel({
    lane,
    layout,
}: {
    lane: LaneRow['lane'];
    layout: TimelineLayout;
}) {
    return (
        <LabelText
            layout={layout}
            text={{
                title: `Unassigned · ${lane.roomTypeName}`,
                detail:
                    lane.units === null
                        ? null
                        : `${lane.units} ${lane.units === 1 ? 'unit' : 'units'}`,
            }}
        />
    );
}

/** The heading of a group of rows, with a button that folds it. */
export function GroupLabel({
    row,
    onToggle,
}: {
    row: Extract<TimelineRow, { kind: 'group' }>;
    onToggle: (groupKey: string) => void;
}) {
    const Chevron = row.collapsed ? ChevronRight : ChevronDown;

    return (
        <button
            type="button"
            aria-expanded={!row.collapsed}
            title={row.collapsed ? 'Expand' : 'Collapse'}
            className="flex w-full min-w-0 items-center gap-2 rounded-md text-left outline-none focus-visible:ring-3 focus-visible:ring-ring/50"
            onClick={() => onToggle(row.groupKey)}
        >
            <Chevron aria-hidden className="size-4 shrink-0" />
            <span className="text-sm font-semibold max-md:line-clamp-2 max-md:text-xs max-md:leading-tight md:truncate">
                {row.title}
            </span>
            {row.collapsed && (
                <span className="ml-auto shrink-0 text-xs text-grid-muted-foreground tabular-nums">
                    {row.count}
                </span>
            )}
        </button>
    );
}

/**
 * The label of a row that folds: a button with the chevron, the name, its (n) and its type. Folded, the row shows the
 * count each night; open, the same row shows the bars. An open room also shows its status, and the first bed of an
 * open dorm its bed name.
 */
export function FoldLabel({
    fold: count,
    room,
    onToggle,
    layout,
    groupBy,
    showStatus,
}: {
    fold: RowFold;
    /** The room or first bed of an open row. */
    room?: Room;
    onToggle: (unitKey: string) => void;
} & LabelOptions) {
    const Chevron = count.open ? ChevronDown : ChevronRight;

    return (
        <div className="flex min-w-0 items-center gap-1 md:gap-2">
            <FoldButton
                count={count}
                Chevron={Chevron}
                onToggle={onToggle}
                text={{
                    title: count.title,
                    detail: foldDetail(count.detail, groupBy, layout),
                }}
                layout={layout}
            />
            {room && room.bedId !== null && (
                <span className="truncate text-sm text-grid-muted-foreground">
                    {room.label}
                </span>
            )}
            {room && showStatus && <RoomStatusIcons room={room} />}
        </div>
    );
}

function FoldButton({
    count,
    Chevron,
    onToggle,
    text,
    layout,
}: {
    count: RowFold;
    Chevron: LucideIcon;
    onToggle: (unitKey: string) => void;
    text: RowLabelText;
    layout: TimelineLayout;
}) {
    return (
        <button
            type="button"
            aria-expanded={count.open}
            title={count.open ? 'Hide bars' : 'Show bars'}
            className="flex min-w-0 flex-1 items-center gap-1 rounded-md text-left outline-none focus-visible:ring-3 focus-visible:ring-ring/50 md:gap-2"
            onClick={() => onToggle(count.unitKey)}
        >
            <Chevron aria-hidden className="size-4 shrink-0" />
            <LabelText text={text} layout={layout} count={count.capacity} />
        </button>
    );
}

/**
 * One night of a count row or a heading: the used or free number, or a dash when it is blocked that night.
 * With Bars a dorm row shows the beds used.
 */
export function CountCell({
    night,
    value,
    strong = false,
}: {
    night: NightCount | undefined;
    value: CellValue;
    strong?: boolean;
}) {
    if (!night) {
        return null;
    }

    const text = cellText(night, value);

    return (
        <div
            className={cn(
                'flex h-full items-center justify-center text-sm tabular-nums',
                strong && 'font-semibold',
                night.blocked && 'text-grid-muted-foreground',
            )}
            title={
                night.blocked
                    ? 'Blocked'
                    : `${night.used} used · ${night.free} free`
            }
        >
            {text}
        </div>
    );
}
