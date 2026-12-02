type Row = App.Data.Facilities.ActivitySessionRowData;
type Session = App.Data.Facilities.FacilityDaySessionData;

/** The places of a session: how many are booked of how many. */
export type Places = { booked: number; capacity: number; unit: string };

/**
 * "4 of 25 people booked, 3 from rooms and 1 non-room." as a plain sentence, with no middle dots. Without the split
 * (while the bookings load) it stops after the places: "4 of 25 people booked."
 */
export function placesLine(
    slot: Places,
    split: { fromRooms: number; nonRoom: number } | null,
): string {
    if (slot.booked === 0) {
        return `No one booked yet. ${slot.capacity} places open.`;
    }

    const booked = `${slot.booked} of ${slot.capacity} ${slot.unit} booked`;

    if (slot.booked > slot.capacity) {
        return `${booked}, ${slot.booked - slot.capacity} over.`;
    }

    if (split === null) {
        return `${booked}.`;
    }

    if (split.nonRoom === 0) {
        return `${booked}, all from rooms.`;
    }

    if (split.fromRooms === 0) {
        return `${booked}, all non-room.`;
    }

    return `${booked}, ${split.fromRooms} from rooms and ${split.nonRoom} non-room.`;
}

/** A session of the day Sheet's table: a group row with its heading, then its bookings. */
export type SessionGroup = {
    key: string;
    /** "12:00–13:00", or null for a facility's day. */
    time: string | null;
    /** "1 of 9 people booked, all from rooms." */
    heading: string;
    /** More booked than How many: the heading shows in the warning tone. */
    over: boolean;
    rows: Row[];
    adults: number;
    children: number;
};

/** The adults and children of some bookings, for a Total row or a folded group. */
export function paxOf(rows: Row[]): { adults: number; children: number } {
    return {
        adults: rows.reduce((sum, row) => sum + row.adults, 0),
        children: rows.reduce((sum, row) => sum + row.children, 0),
    };
}

/**
 * The day Sheet's sessions as the groups of one table, in the server's time order. A session's group row shows its
 * times, then the Session Sheet's sentence, set apart by space (no middle dot). A session with no bookings has no rows, so its group row does not fold.
 * See docs/33-facilities/05-timeline-and-report.md#day-sheet.
 */
export function sessionGroups(sessions: Session[]): SessionGroup[] {
    return sessions.map((session) => ({
        key: `${session.startsAt ?? 'day'}-${session.endsAt ?? ''}`,
        time:
            session.startsAt === null
                ? null
                : `${session.startsAt}–${session.endsAt}`,
        heading:
            session.startsAt === null || session.booked === null
                ? `${session.rows.length} ${session.rows.length === 1 ? 'booking' : 'bookings'}, by start time.`
                : placesLine(
                      {
                          booked: session.booked,
                          capacity: session.capacity,
                          unit: session.unit,
                      },
                      session,
                  ),
        over: session.booked !== null && session.booked > session.capacity,
        rows: session.rows,
        ...paxOf(session.rows),
    }));
}
