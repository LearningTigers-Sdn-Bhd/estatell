import { ActivitySessionCard } from '@/components/pms/facilities/activity-session-card';
import type { CrewItem } from '@/components/pms/facilities/activity-crew-cell';
import { weekDays, weekRows } from '@/components/pms/facilities/activity-week';
import { buildDateColumns } from '@/components/pms/grid/date-columns';
import { cn } from '@/lib/utils';

type Slot = App.Data.Facilities.ActivitySlotData;

/** "Monday 30 Nov" for a `Y-m-d` date, the heading of a day on mobile. */
function dayHeading(date: string): string {
    return new Date(`${date}T00:00:00Z`).toLocaleDateString('en-GB', {
        weekday: 'long',
        day: 'numeric',
        month: 'short',
        timeZone: 'UTC',
    });
}

/**
 * The Activity Calendar's Week view: a time column and seven day columns, one row per hour a session starts in, and a
 * slim "No sessions" row over a gap of an hour or more (`weekRows`). Sessions of the same hour stack full width in their
 * cell by start time, so the row grows to its fullest cell and no name is cut. Below `md` it is a list of days. A card
 * opens the Session Sheet. Not the `pms/grid` engine, whose rows have one fixed height, but it uses its `grid-*` colours
 * and two-line day headers (weekday over "30 Nov"), shades weekend nights and today as the Timeline does, and scrolls
 * inside its own box with the day header and time column kept in view. See docs/33-facilities/07-activities.md#week-view.
 */
export function ActivityWeekGrid({
    from,
    today,
    weekendDays,
    slots,
    guides,
    boats,
    onOpen,
}: {
    from: string;
    today: string;
    /** ISO weekdays whose nights are weekend nights, shaded as on the Timeline. */
    weekendDays: number[];
    slots: Slot[];
    guides: CrewItem[];
    boats: CrewItem[];
    onOpen: (slot: Slot) => void;
}) {
    const days = weekDays(from);
    const columns = buildDateColumns(days, today, weekendDays);
    const rows = weekRows(slots);
    const card = (slot: Slot) => (
        <ActivitySessionCard
            key={`${slot.facilityId}|${slot.startsAt}|${slot.endsAt}`}
            slot={slot}
            guides={guides}
            boats={boats}
            onOpen={() => onOpen(slot)}
        />
    );

    return (
        <>
            <div className="hidden min-h-0 flex-1 overflow-auto overscroll-contain rounded-lg border border-grid-line bg-grid-surface md:block">
                <div className="grid min-w-3xl grid-cols-[4rem_repeat(7,minmax(0,1fr))]">
                    <div className="sticky top-0 left-0 z-30 border-b border-grid-line bg-grid-header" />
                    {columns.map((column) => (
                        <div
                            key={column.date}
                            className="sticky top-0 z-20 border-b border-l border-grid-line bg-grid-header"
                            aria-current={column.isToday ? 'date' : undefined}
                        >
                            <div
                                className={cn(
                                    'flex h-full flex-col items-center justify-center py-1.5 text-xs text-grid-header-foreground tabular-nums',
                                    column.isWeekend && 'bg-grid-weekend',
                                    column.isToday &&
                                        'bg-grid-today font-medium text-grid-today-foreground',
                                )}
                            >
                                <span>{column.weekday}</span>
                                <span
                                    className={cn(
                                        'text-sm',
                                        column.isToday
                                            ? 'text-grid-today-foreground'
                                            : 'text-grid-foreground',
                                    )}
                                >
                                    {column.day} {column.month}
                                </span>
                            </div>
                        </div>
                    ))}
                    {rows.map((row) =>
                        row.kind === 'gap' ? (
                            <div
                                key={`gap-${row.from}`}
                                className="col-span-full flex items-center gap-2 border-b border-grid-line bg-grid-header px-2 py-1 text-xs text-grid-header-foreground tabular-nums"
                            >
                                <span className="sticky left-2">
                                    {row.from}–{row.to}
                                </span>
                                <span>No sessions</span>
                            </div>
                        ) : (
                            <div key={row.hour} className="contents">
                                <div className="sticky left-0 z-10 border-b border-grid-line bg-grid-header px-2 py-2 text-sm text-grid-header-foreground tabular-nums">
                                    {row.hour}
                                </div>
                                {columns.map((column) => (
                                    <div
                                        key={column.date}
                                        className={cn(
                                            'flex flex-col gap-1.5 border-b border-l border-grid-line p-1.5',
                                            column.isWeekend &&
                                                'bg-grid-weekend',
                                            column.isToday &&
                                                'bg-grid-today-soft',
                                        )}
                                    >
                                        {(row.days[column.date] ?? []).map(
                                            card,
                                        )}
                                    </div>
                                ))}
                            </div>
                        ),
                    )}
                </div>
            </div>

            <div className="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto overscroll-contain md:hidden">
                {days.map((day) => {
                    const daySlots = slots.filter((slot) => slot.date === day);

                    return (
                        <section key={day} className="flex flex-col gap-2">
                            <h3
                                className={cn(
                                    'text-sm font-medium',
                                    day === today && 'text-primary',
                                )}
                            >
                                {dayHeading(day)}
                            </h3>
                            {daySlots.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    No sessions.
                                </p>
                            ) : (
                                daySlots
                                    .toSorted((a, b) =>
                                        a.startsAt.localeCompare(b.startsAt),
                                    )
                                    .map(card)
                            )}
                        </section>
                    );
                })}
            </div>
        </>
    );
}
