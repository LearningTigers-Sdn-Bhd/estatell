import { ListChecks, Package, Plus, UserRound } from 'lucide-react';
import type { ReactNode } from 'react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { TONE_BAR_CLASSES } from '@/components/pms/tone-bar';
import { cn } from '@/lib/utils';
import type { CellValue, NightCount } from './cell-values';
import { facilityCellNumber } from './facility-rows';
import type { FacilityCellView } from './facility-rows';
import { LabelText } from './room-row';
import type { TimelineLayout } from './row-label';

type Facility = App.Data.Facilities.FacilityTimelineRowData;

/** The label of a facility row: its name and its How many, under it (Normal) or beside it (Compact). */
export function FacilityLabel({
    facility,
    layout,
}: {
    facility: Facility;
    layout: TimelineLayout;
}) {
    return (
        <LabelText
            layout={layout}
            text={{
                title: facility.name,
                detail: facility.single
                    ? '1 item'
                    : `${facility.capacity} ${facility.unit}`,
            }}
        />
    );
}

function dayLabel(date: string): string {
    return new Date(`${date}T00:00:00Z`).toLocaleDateString('en-GB', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        timeZone: 'UTC',
    });
}

/**
 * One activity or facility on one date. With Bars a day with bookings shows a bar that fills the cell, with how many
 * are booked and a person or item icon; a day with none is empty. Occupancy shows the most booked at one time, blank when none, and Availability what is left of How many.
 * A click opens a menu: **New booking** and, on a day with bookings, **View sessions** (the day Sheet).
 * See docs/33-facilities/05-timeline-and-report.md#facilities-section-on-the-timeline-view.
 */
export function FacilityDayCell({
    facility,
    date,
    view,
    value,
    night,
    onBook,
    onViewDay,
}: {
    facility: Facility;
    date: string;
    view: FacilityCellView;
    value: CellValue;
    night: NightCount | undefined;
    /** Opens the Book flow. Left out without `facilities.book`. */
    onBook?: (facility: Facility, date: string) => void;
    /** Opens the day Sheet. */
    onViewDay?: (facility: Facility, date: string) => void;
}) {
    const hasBookings = view.count !== null;
    const canView = hasBookings && onViewDay !== undefined;
    const content = cellContent(facility, view, value, night);

    if (!onBook && !canView) {
        return content;
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                render={
                    <button
                        type="button"
                        title={hasBookings ? view.title : undefined}
                        aria-label={`${facility.name}, ${dayLabel(date)}: ${hasBookings ? view.title : 'No bookings'}`}
                        className="absolute inset-0 cursor-pointer outline-none hover:bg-grid-hover focus-visible:ring-3 focus-visible:ring-ring/50"
                    />
                }
            >
                {content}
            </DropdownMenuTrigger>
            <DropdownMenuContent className="w-auto min-w-44">
                <DropdownMenuGroup>
                    <DropdownMenuLabel>
                        {facility.name} · {dayLabel(date)}
                    </DropdownMenuLabel>
                    {onBook && (
                        <DropdownMenuItem
                            onClick={() => onBook(facility, date)}
                        >
                            <Plus />
                            New booking
                        </DropdownMenuItem>
                    )}
                    {canView && (
                        <DropdownMenuItem
                            onClick={() => onViewDay(facility, date)}
                        >
                            <ListChecks />
                            View sessions
                        </DropdownMenuItem>
                    )}
                </DropdownMenuGroup>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

/** What the cell shows for the Cell value: the day's bar, the busiest count, or what is left. */
function cellContent(
    facility: Facility,
    view: FacilityCellView,
    value: CellValue,
    night: NightCount | undefined,
): ReactNode {
    if (value !== 'bars') {
        const number = facilityCellNumber(value, night);

        return (
            <span
                className={cn(
                    'pointer-events-none absolute inset-0 flex items-center justify-center text-sm tabular-nums',
                    number.warning && 'font-semibold text-warning',
                )}
            >
                {number.text}
            </span>
        );
    }

    if (view.count === null) {
        return null;
    }

    const Icon = facility.bookedBy === 'person' ? UserRound : Package;

    const tone = TONE_BAR_CLASSES[view.full ? 'warning' : 'info'];

    return (
        <span
            className={cn(
                'pointer-events-none absolute inset-1 isolate flex items-center overflow-hidden border-y border-r border-l-4 bg-background px-2 text-left text-xs',
                tone.border,
                view.full && 'font-semibold',
                view.tentative &&
                    'border-border bg-[repeating-linear-gradient(135deg,transparent_0_6px,var(--color-border)_6px_12px)] text-muted-foreground',
            )}
        >
            {!view.tentative && (
                <span
                    aria-hidden
                    className={cn('absolute inset-0 -z-10', tone.tint)}
                />
            )}
            <span className="flex min-w-0 items-center gap-1 tabular-nums">
                {view.count}
                <Icon aria-hidden className="size-3.5 shrink-0" />
                {view.full && <span className="truncate">Full</span>}
            </span>
        </span>
    );
}
