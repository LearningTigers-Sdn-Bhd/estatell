import { useDraggable } from '@dnd-kit/core';
import { Baby, Diamond, Layers, User } from 'lucide-react';
import { BookingSourceBadge } from '@/components/pms/booking-source-badge';
import { HoverCard, HoverCardTrigger } from '@/components/ui/hover-card';
import type { MouseEvent } from 'react';
import { cn } from '@/lib/utils';
import { StayHoverCard } from './bar-hover-card';
import { EdgeHandle } from './edge-handle';
import { barBox, type Bar } from './project-bars';
import type { EdgeHandles } from './resize-target';
import { isUnassignedRow } from './unassigned-lane';
import type { StayDragData } from './use-timeline-drag';
import { TONE_BAR_CLASSES } from '@/components/pms/tone-bar';

type Stay = App.Data.StayView.StayData;
type Room = App.Data.StayView.RoomRowData;

/** The words a screen reader reads for a stay bar. */
export function stayLabel(stay: Stay, bar: Bar, dates: string[]): string {
    const guests = `${stay.adults} adult${stay.adults === 1 ? '' : 's'}${stay.children > 0 ? `, ${stay.children} child${stay.children === 1 ? '' : 'ren'}` : ''}`;

    return [
        stay.guestLabel ?? 'No guest named',
        stay.groupName ? `group ${stay.groupName}` : null,
        `via ${stay.source.name}`,
        guests,
        stay.unitCount > 1 ? `${stay.unitCount} units` : null,
        stay.status.label,
        `${dates[bar.start]} to ${dates[bar.start + bar.span - 1]}`,
        stay.balanceDue ? 'balance due' : null,
    ]
        .filter(Boolean)
        .join(', ');
}

/**
 * One segment of a stay, drawn over the cells of its row. The status label is always in the text, so colour never
 * carries meaning alone. A group booking has a marker and the group name; the other bars of the group light up when
 * one is hovered. A bar that `canDrag` can be dragged to another row; a short press is still a click. The edges in
 * `handles` carry a handle that drags the arrival or the departure. A click opens the peek sheet; a double click opens
 * the reservation.
 */
export function StayBar({
    stay,
    room,
    bar,
    dates,
    labelWidth,
    columnWidth,
    oneLine = false,
    highlighted,
    canDrag,
    handles,
    onHover,
    onOpen,
    onOpenReservation,
}: {
    stay: Stay;
    /** The row the bar is in, when it is on screen. */
    room: Room | undefined;
    bar: Bar;
    dates: string[];
    labelWidth: number;
    columnWidth: number;
    /** Compact layout: the guest counts sit after the name on one line. */
    oneLine?: boolean;
    highlighted: boolean;
    canDrag: boolean;
    handles: EdgeHandles;
    onHover: (reservationId: number | null) => void;
    /** `now` is true for a keyboard click or a touch tap, which never waits for a double click. */
    onOpen: (unitId: number, now: boolean) => void;
    /** Opens the reservation on a double click and from the hover card. Left out without `reservations.view`. */
    onOpenReservation?: (reservationId: number) => void;
}) {
    const grouped = stay.groupName !== null;
    const tone = TONE_BAR_CLASSES[stay.status.tone];
    const { listeners, setNodeRef, isDragging } = useDraggable({
        id: bar.id,
        data: { kind: 'move', stay } satisfies StayDragData,
        disabled: !canDrag,
    });

    return (
        <>
            <HoverCard>
                <HoverCardTrigger
                    delay={300}
                    render={
                        <button
                            ref={setNodeRef}
                            type="button"
                            data-unit-id={stay.unitId}
                            aria-label={stayLabel(stay, bar, dates)}
                            className={cn(
                                'pointer-events-auto absolute inset-y-0 isolate flex cursor-pointer gap-0.5 overflow-hidden border-y border-l-4 bg-background px-2 text-left text-xs text-foreground outline-none focus-visible:ring-3 focus-visible:ring-ring/50',
                                oneLine
                                    ? 'items-center'
                                    : 'flex-col justify-center',
                                tone.border,
                                bar.openStart && 'border-l-0',
                                !bar.openEnd && 'border-r',
                                highlighted && 'ring-2 ring-ring',
                                isDragging && 'opacity-50',
                            )}
                            style={barBox(bar, labelWidth, columnWidth)}
                            {...listeners}
                            onClick={(event) => {
                                // The later clicks of a double or triple click belong to the double click.
                                if (onOpenReservation && event.detail > 1) {
                                    return;
                                }

                                onOpen(stay.unitId, opensAtOnce(event));
                            }}
                            onDoubleClick={
                                onOpenReservation
                                    ? () =>
                                          onOpenReservation(stay.reservationId)
                                    : undefined
                            }
                            onMouseEnter={() =>
                                grouped
                                    ? onHover(stay.reservationId)
                                    : undefined
                            }
                            onMouseLeave={() =>
                                grouped ? onHover(null) : undefined
                            }
                        />
                    }
                >
                    <span
                        aria-hidden
                        className={cn('absolute inset-0 -z-10', tone.tint)}
                    />
                    {bar.openStart && (
                        <span
                            aria-hidden
                            className={cn(
                                'absolute inset-y-0 left-0 border-l-2 border-dashed',
                                tone.border,
                            )}
                        />
                    )}
                    <span
                        className={cn(
                            'flex min-w-0 items-center gap-1',
                            oneLine && 'flex-1',
                        )}
                    >
                        <BookingSourceBadge
                            source={stay.source}
                            size="sm"
                            tooltip={false}
                            className="rounded-none"
                        />
                        {grouped && (
                            <Diamond
                                aria-hidden
                                className="size-3 shrink-0 fill-current"
                            />
                        )}
                        <span
                            className={cn(
                                'min-w-0 truncate',
                                oneLine ? 'shrink' : 'flex-1',
                            )}
                        >
                            {grouped && (
                                <span className="font-medium">
                                    {stay.groupName} ·{' '}
                                </span>
                            )}
                            {stay.guestLabel ?? 'No guest named'}
                        </span>
                        {oneLine && (
                            <GuestCounts
                                stay={stay}
                                className="shrink-0 grow pl-1"
                            />
                        )}
                        {bar.span >= (oneLine ? 3 : 2) && (
                            <span className="shrink-0 text-muted-foreground">
                                {stay.status.label}
                            </span>
                        )}
                    </span>
                    {!oneLine && <GuestCounts stay={stay} className="pl-6" />}
                    {stay.balanceDue && (
                        <span
                            aria-hidden
                            className="absolute inset-y-0 right-0 w-1 bg-warning"
                        />
                    )}
                </HoverCardTrigger>
                <StayHoverCard
                    stay={stay}
                    room={room}
                    unassigned={isUnassignedRow(bar.rowKey)}
                    canViewReservation={onOpenReservation !== undefined}
                />
            </HoverCard>
            {(['left', 'right'] as const).map(
                (edge) =>
                    handles[edge] && (
                        <EdgeHandle
                            key={edge}
                            stay={stay}
                            bar={bar}
                            edge={edge}
                            labelWidth={labelWidth}
                            columnWidth={columnWidth}
                        />
                    ),
            )}
        </>
    );
}

/** A keyboard click (`detail` 0) or a touch tap has no double click to wait for. */
function opensAtOnce(event: MouseEvent<HTMLButtonElement>): boolean {
    const { nativeEvent } = event;

    return (
        event.detail === 0 ||
        ('pointerType' in nativeEvent && nativeEvent.pointerType === 'touch')
    );
}

/** Adults, children and, for a stay of more than one unit, the unit count, each with its icon. */
function GuestCounts({ stay, className }: { stay: Stay; className?: string }) {
    return (
        <span
            aria-hidden
            className={cn(
                'flex items-center gap-2 text-muted-foreground tabular-nums',
                className,
            )}
        >
            <span className="flex shrink-0 items-center gap-0.5">
                <User className="size-3" />
                {stay.adults}
            </span>
            {stay.children > 0 && (
                <span className="flex shrink-0 items-center gap-0.5">
                    <Baby className="size-3" />
                    {stay.children}
                </span>
            )}
            {stay.unitCount > 1 && (
                <span className="flex shrink-0 items-center gap-0.5">
                    <Layers className="size-3" />
                    {stay.unitCount}
                </span>
            )}
        </span>
    );
}
