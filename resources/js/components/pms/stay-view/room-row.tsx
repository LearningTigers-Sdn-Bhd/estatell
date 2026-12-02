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

/** The label of a room or bed row: its name, its type and the housekeeping status with a text alternative. */
export function RoomLabel({ room }: { room: Room }) {
    const isBed = room.bedId !== null;

    return (
        <div className="flex min-w-0 items-center gap-2">
            <span className="flex min-w-0 flex-1 flex-col">
                <span className={cn('truncate text-sm', isBed && 'pl-3')}>
                    {isBed ? `Bed ${room.label}` : room.label}
                </span>
                <span
                    className={cn(
                        'truncate text-xs text-grid-muted-foreground',
                        isBed && 'pl-3',
                    )}
                >
                    {isBed
                        ? `${room.roomNumber} · ${room.roomTypeName}`
                        : room.roomTypeName}
                </span>
            </span>
            <RoomStatusIcons room={room} />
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
export function BedOnlyLabel({ room }: { room: Room }) {
    return (
        <div className="flex min-w-0 items-center justify-end gap-2">
            <span className="truncate text-sm text-grid-muted-foreground">
                {room.label}
            </span>
            <RoomStatusIcons room={room} />
        </div>
    );
}

/**
 * The label of a row of an unassigned lane: the room type and, on the first row, how many units wait for a room.
 * The lane is not a room, so it has no housekeeping status.
 */
export function LaneLabel({ lane }: { lane: LaneRow['lane'] }) {
    return (
        <span className="flex min-w-0 flex-col">
            <span className="truncate text-sm">
                Unassigned · {lane.roomTypeName}
            </span>
            {lane.units !== null && (
                <span className="truncate text-xs text-grid-muted-foreground tabular-nums">
                    {lane.units} {lane.units === 1 ? 'unit' : 'units'}
                </span>
            )}
        </span>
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
            <span className="truncate text-sm font-semibold">{row.title}</span>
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
}: {
    fold: RowFold;
    /** The room or first bed of an open row. */
    room?: Room;
    onToggle: (unitKey: string) => void;
}) {
    const Chevron = count.open ? ChevronDown : ChevronRight;

    return (
        <div className="flex min-w-0 items-center gap-2">
            <FoldButton count={count} Chevron={Chevron} onToggle={onToggle} />
            {room && room.bedId !== null && (
                <span className="truncate text-sm text-grid-muted-foreground">
                    {room.label}
                </span>
            )}
            {room && <RoomStatusIcons room={room} />}
        </div>
    );
}

function FoldButton({
    count,
    Chevron,
    onToggle,
}: {
    count: RowFold;
    Chevron: LucideIcon;
    onToggle: (unitKey: string) => void;
}) {
    return (
        <button
            type="button"
            aria-expanded={count.open}
            title={count.open ? 'Hide bars' : 'Show bars'}
            className="flex min-w-0 flex-1 items-center gap-2 rounded-md text-left outline-none focus-visible:ring-3 focus-visible:ring-ring/50"
            onClick={() => onToggle(count.unitKey)}
        >
            <Chevron aria-hidden className="size-4 shrink-0" />
            <span className="flex min-w-0 flex-1 flex-col">
                <span className="truncate text-sm">
                    {count.title}{' '}
                    <span className="text-grid-muted-foreground tabular-nums">
                        ({count.capacity})
                    </span>
                </span>
                <span className="truncate text-xs text-grid-muted-foreground">
                    {count.detail}
                </span>
            </span>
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
