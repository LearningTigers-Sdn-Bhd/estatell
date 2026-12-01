import { ActivitySessionCard } from '@/components/pms/facilities/activity-session-card';
import type { CrewItem } from '@/components/pms/facilities/activity-crew-cell';
import { weekDays, weekRows } from '@/components/pms/facilities/activity-week';
import { cn } from '@/lib/utils';

type Slot = App.Data.Facilities.ActivitySlotData;

/** "Mon 30" for a `Y-m-d` date. */
function columnLabel(date: string): string {
    return new Date(`${date}T00:00:00Z`).toLocaleDateString('en-GB', {
        weekday: 'short',
        day: 'numeric',
        timeZone: 'UTC',
    });
}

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
 * The Activity Calendar's Week view: a time column and seven day columns, one row per start time used in the week.
 * Sessions that start together stack full width in their cell, so the row grows to its fullest cell and no name is
 * cut. Below `md` it is a list of days. A card opens the Session Sheet. Not the `pms/grid` engine, whose rows have one
 * fixed height. See docs/33-facilities/07-activities.md#week-view.
 */
export function ActivityWeekGrid({
    from,
    today,
    slots,
    guides,
    boats,
    onOpen,
}: {
    from: string;
    today: string;
    slots: Slot[];
    guides: CrewItem[];
    boats: CrewItem[];
    onOpen: (slot: Slot) => void;
}) {
    const days = weekDays(from);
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
            <div className="hidden overflow-x-auto rounded-lg border md:block">
                <div className="grid min-w-3xl grid-cols-[4rem_repeat(7,minmax(0,1fr))]">
                    <div className="border-b bg-muted" />
                    {days.map((day) => (
                        <div
                            key={day}
                            className={cn(
                                'border-b border-l bg-muted px-2 py-2 text-center text-sm font-medium tabular-nums',
                                day === today && 'text-primary',
                            )}
                            aria-current={day === today ? 'date' : undefined}
                        >
                            {columnLabel(day)}
                        </div>
                    ))}
                    {rows.map((row) => (
                        <div key={row.startsAt} className="contents">
                            <div className="border-b px-2 py-2 text-sm text-muted-foreground tabular-nums">
                                {row.startsAt}
                            </div>
                            {days.map((day) => (
                                <div
                                    key={day}
                                    className={cn(
                                        'flex flex-col gap-1.5 border-b border-l p-1.5',
                                        day === today && 'bg-primary/5',
                                    )}
                                >
                                    {(row.days[day] ?? []).map(card)}
                                </div>
                            ))}
                        </div>
                    ))}
                </div>
            </div>

            <div className="flex flex-col gap-4 md:hidden">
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
