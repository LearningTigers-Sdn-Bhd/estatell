type Slot = Pick<
    App.Data.Facilities.ActivitySlotData,
    'date' | 'startsAt' | 'endsAt' | 'booked' | 'bookings'
>;

/**
 * One row of the Week view: an hour (`"06:00"`) with the sessions of each day that start in it, or a gap when no
 * session runs on any day of the week from `from` to `to`.
 */
export type WeekRow<S extends Slot> =
    | { kind: 'hour'; hour: string; days: Record<string, S[]> }
    | { kind: 'gap'; from: string; to: string };

/** A gap shorter than this gets no row of its own. */
const MIN_GAP_MINUTES = 60;

const minutesOf = (time: string): number =>
    Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));

const timeOf = (minutes: number): string =>
    `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;

/** A `Y-m-d` date moved by whole days, in UTC so it never shifts. */
export function shiftDay(date: string, days: number): string {
    const value = new Date(`${date}T00:00:00Z`);
    value.setUTCDate(value.getUTCDate() + days);

    return value.toISOString().slice(0, 10);
}

/** The seven dates of the week that starts on `from` (a Monday). */
export function weekDays(from: string): string[] {
    return Array.from({ length: 7 }, (_, index) => shiftDay(from, index));
}

/**
 * The rows of the Week view: one for each hour a session starts in, on any day of the week, in time order. A session sits
 * in the row of the hour it starts in, however long it runs. In a cell, sessions sort by start time, then in the order
 * the server sent them (activity order). Hours where nothing starts have no row. Between two rows, a gap row shows time
 * when no session runs on any day, from the latest end so far to the next start, when it is at least an hour long.
 * See docs/33-facilities/07-activities.md#week-view.
 */
export function weekRows<S extends Slot>(slots: S[]): WeekRow<S>[] {
    const sorted = slots.toSorted((a, b) =>
        a.startsAt.localeCompare(b.startsAt),
    );
    const hours = new Map<
        string,
        { kind: 'hour'; hour: string; days: Record<string, S[]> }
    >();

    for (const slot of sorted) {
        const hour = `${slot.startsAt.slice(0, 2)}:00`;
        const row = hours.get(hour) ?? {
            kind: 'hour' as const,
            hour,
            days: {},
        };
        (row.days[slot.date] ??= []).push(slot);
        hours.set(hour, row);
    }

    const rows: WeekRow<S>[] = [];
    let latestEnd = 0;

    for (const row of [...hours.values()].sort((a, b) =>
        a.hour.localeCompare(b.hour),
    )) {
        const start = minutesOf(row.hour);

        if (rows.length > 0 && start - latestEnd >= MIN_GAP_MINUTES) {
            rows.push({ kind: 'gap', from: timeOf(latestEnd), to: row.hour });
        }

        rows.push(row);

        for (const daySlots of Object.values(row.days)) {
            for (const slot of daySlots) {
                latestEnd = Math.max(latestEnd, minutesOf(slot.endsAt));
            }
        }
    }

    return rows;
}

/**
 * The sessions the calendar shows: only those with a Tentative or Confirmed booking. A day with none stays blank.
 * See docs/33-facilities/07-activities.md#activity-calendar.
 */
export function bookedSlots<S extends Slot>(slots: S[]): S[] {
    return slots.filter((slot) => slot.bookings > 0);
}

/** "3 sessions booked, 21 people." for the booked sessions on view, or null when there are none. */
export function sessionSummary(slots: Slot[]): string | null {
    const booked = bookedSlots(slots);

    if (booked.length === 0) {
        return null;
    }

    const people = booked.reduce((sum, slot) => sum + slot.booked, 0);

    return `${booked.length} ${booked.length === 1 ? 'session' : 'sessions'} booked, ${people} ${people === 1 ? 'person' : 'people'}.`;
}
