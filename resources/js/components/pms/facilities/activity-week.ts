type Slot = Pick<
    App.Data.Facilities.ActivitySlotData,
    'date' | 'startsAt' | 'booked' | 'bookings'
>;

/** One row of the Week view: a start time, with the sessions of each day that start then. */
export type WeekRow<S extends Slot> = {
    startsAt: string;
    days: Record<string, S[]>;
};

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
 * The rows of the Week view: one for each start time used in the week, in time order. In a day, sessions that start at
 * the same time stack in the order the server sent them (activity order). Hours with no session have no row.
 * See docs/33-facilities/07-activities.md#week-view.
 */
export function weekRows<S extends Slot>(slots: S[]): WeekRow<S>[] {
    const rows = new Map<string, WeekRow<S>>();

    for (const slot of slots) {
        const row = rows.get(slot.startsAt) ?? {
            startsAt: slot.startsAt,
            days: {},
        };
        (row.days[slot.date] ??= []).push(slot);
        rows.set(slot.startsAt, row);
    }

    return [...rows.values()].sort((a, b) =>
        a.startsAt.localeCompare(b.startsAt),
    );
}

/** "3 of 14 sessions booked · 21 people" for the sessions on view, or null when there are none. */
export function sessionSummary(slots: Slot[]): string | null {
    if (slots.length === 0) {
        return null;
    }

    const people = slots.reduce((sum, slot) => sum + slot.booked, 0);
    const booked = slots.filter((slot) => slot.bookings > 0).length;

    return `${booked} of ${slots.length} ${slots.length === 1 ? 'session' : 'sessions'} booked · ${people} ${people === 1 ? 'person' : 'people'}`;
}
