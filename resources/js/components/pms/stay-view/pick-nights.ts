import { nightKey } from './bookable-cell';
import type { CellAction } from './bookable-cell';
import { dayAfter, nightCount, placeLabel } from './stay-places';

type Room = App.Data.StayView.RoomRowData;

/** The nights picked in one or more rows, first to last. `rowKeys` are in grid order. */
export type NightPick = {
    rowKeys: string[];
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
 * The index of the row under the pointer, from the pressed row and how far the pointer is below its top edge (negative
 * above it). Rows have fixed heights, so this needs no lookup in the page. It stops at the first and last row.
 */
export function rowIndexAt(
    heights: number[],
    start: number,
    offset: number,
): number {
    let index = start;
    let rest = offset;

    if (rest >= 0) {
        while (index < heights.length - 1 && rest >= heights[index]) {
            rest -= heights[index];
            index += 1;
        }

        return index;
    }

    while (index > 0 && rest < 0) {
        index -= 1;
        rest += heights[index];
    }

    return index;
}

/**
 * The nights a drag on empty cells picks: a box from the pressed cell towards the cell under the pointer. `rowKeys`
 * are the room and bed rows from the pressed row towards the pointer's row, pressed row first; other rows are left out
 * by the caller. Rows are taken while the pressed night is free in them. Then nights are taken while they are free in
 * every taken row: the box stops before a night a stay or a block holds, before the `limit`, and at the loaded dates.
 * A pressed night that cannot be picked gives no pick. Display only; booking and blocking keep their own checks.
 */
export function pickNights({
    rowKeys,
    from,
    to,
    dates,
    taken,
    limit,
}: {
    rowKeys: string[];
    from: string;
    to: string;
    dates: string[];
    taken: ReadonlySet<string>;
    limit: string;
}): NightPick | null {
    const freeIn = (rowKey: string, index: number) =>
        index >= 0 &&
        index < dates.length &&
        dates[index] >= limit &&
        !taken.has(nightKey(rowKey, dates[index]));
    const start = dates.indexOf(from);
    const rows: string[] = [];

    for (const rowKey of rowKeys) {
        if (!freeIn(rowKey, start)) {
            break;
        }

        rows.push(rowKey);
    }

    if (rows.length === 0) {
        return null;
    }

    const target =
        to < dates[0]
            ? 0
            : to > dates[dates.length - 1]
              ? dates.length - 1
              : dates.indexOf(to);
    const step = target < start ? -1 : 1;
    let end = start;

    while (
        end !== target &&
        target !== -1 &&
        rows.every((rowKey) => freeIn(rowKey, end + step))
    ) {
        end += step;
    }

    const [first, last] = step === 1 ? [start, end] : [end, start];

    return { rowKeys: rows, firstNight: dates[first], lastNight: dates[last] };
}

/**
 * What the cell menu offers for a pick. New booking needs `reservations.manage`. Block room needs `rooms.block`, a
 * first night on or after `today`, and one row or whole rooms only, because a block takes several rooms or one bed.
 */
export function pickActions({
    rooms,
    pick,
    canManageReservations,
    canBlockRooms,
    today,
}: {
    rooms: Room[];
    pick: NightPick;
    canManageReservations: boolean;
    canBlockRooms: boolean;
    today: string;
}): CellAction[] {
    const blockable =
        rooms.length === 1 || rooms.every((room) => room.bedId === null);

    return [
        ...(canManageReservations ? (['booking'] as const) : []),
        ...(canBlockRooms && pick.firstNight >= today && blockable
            ? (['block'] as const)
            : []),
    ];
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

function count(amount: number, one: string, many: string): string {
    return `${amount} ${amount === 1 ? one : many}`;
}

/**
 * The label of a pick: "202 · 27 – 30 Oct · 3 nights" for one row, where a bed row names the bed and its room, or
 * "3 rooms" / "2 beds" / "1 room, 2 beds" for several.
 */
export function pickLabel(rooms: Room[], pick: NightPick): string {
    const departure = dayAfter(pick.lastNight);
    const nights = nightCount(pick.firstNight, departure);
    const beds = rooms.filter((room) => room.bedId !== null).length;
    const wholeRooms = rooms.length - beds;
    const place =
        rooms.length === 1
            ? rooms[0].bedId === null
                ? rooms[0].roomNumber
                : placeLabel(rooms[0])
            : [
                  wholeRooms > 0 ? count(wholeRooms, 'room', 'rooms') : '',
                  beds > 0 ? count(beds, 'bed', 'beds') : '',
              ]
                  .filter(Boolean)
                  .join(', ');

    return `${place} · ${rangeLabel(pick.firstNight, departure)} · ${count(nights, 'night', 'nights')}`;
}
