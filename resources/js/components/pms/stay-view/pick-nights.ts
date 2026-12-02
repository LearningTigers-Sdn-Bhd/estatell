import { nightKey } from './bookable-cell';
import { dayAfter, nightCount, placeLabel } from './stay-places';

type Room = App.Data.StayView.RoomRowData;

/** The nights picked in one row, first to last. */
export type NightPick = {
    rowKey: string;
    firstNight: string;
    lastNight: string;
};

/**
 * The first night a pick may take: the business date for a user who can book, else the property's calendar date
 * (`today`), because room blocks use that date. Block room still needs the first picked night to be today or later.
 */
export function pickLimit({
    canManageReservations,
    businessDate,
    today,
}: {
    canManageReservations: boolean;
    businessDate: string;
    today: string;
}): string {
    return canManageReservations ? businessDate : today;
}

/**
 * The nights a drag on empty cells picks in one row, from the pressed night towards the night under the pointer. The
 * pick stops before a night a stay or a block holds, before the `limit`, and at the loaded dates. A pressed
 * night that cannot be picked gives no pick. Display only; booking and blocking keep their own checks.
 */
export function pickNights({
    rowKey,
    from,
    to,
    dates,
    taken,
    limit,
}: {
    rowKey: string;
    from: string;
    to: string;
    dates: string[];
    taken: ReadonlySet<string>;
    limit: string;
}): NightPick | null {
    const free = (index: number) =>
        index >= 0 &&
        index < dates.length &&
        dates[index] >= limit &&
        !taken.has(nightKey(rowKey, dates[index]));
    const start = dates.indexOf(from);

    if (!free(start)) {
        return null;
    }

    const target =
        to < dates[0]
            ? 0
            : to > dates.at(-1)!
              ? dates.length - 1
              : dates.indexOf(to);
    const step = target < start ? -1 : 1;
    let end = start;

    while (end !== target && target !== -1 && free(end + step)) {
        end += step;
    }

    const [first, last] = step === 1 ? [start, end] : [end, start];

    return { rowKey, firstNight: dates[first], lastNight: dates[last] };
}

/** A date range as a person reads it: "27 – 30 Oct", or "30 Oct – 2 Nov" across months. */
function rangeLabel(from: string, to: string): string {
    const format = (date: string, withMonth: boolean) =>
        new Intl.DateTimeFormat(undefined, {
            day: 'numeric',
            ...(withMonth ? { month: 'short' } : {}),
            timeZone: 'UTC',
        }).format(new Date(`${date}T00:00:00Z`));

    return `${format(from, from.slice(0, 7) !== to.slice(0, 7))} – ${format(to, true)}`;
}

/** The label of a pick: "202 · 27 – 30 Oct · 3 nights". A bed row names the bed and its room. */
export function pickLabel(room: Room, pick: NightPick): string {
    const departure = dayAfter(pick.lastNight);
    const nights = nightCount(pick.firstNight, departure);
    const place = room.bedId === null ? room.roomNumber : placeLabel(room);

    return `${place} · ${rangeLabel(pick.firstNight, departure)} · ${nights} ${nights === 1 ? 'night' : 'nights'}`;
}
