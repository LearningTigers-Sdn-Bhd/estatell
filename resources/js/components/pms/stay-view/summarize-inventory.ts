import { blockRowKeys } from './project-bars';
import { isUnassignedRow, unassignedRoomType } from './unassigned-lane';

type Room = App.Data.StayView.RoomRowData;
type Stay = App.Data.StayView.StayData;
type Block = App.Data.StayView.BlockData;

export type InventoryDay = {
    date: string;
    /** Rows shown: rooms, or beds in a dorm. */
    total: number;
    occupied: number;
    blocked: number;
    /** Rows not occupied and not blocked. */
    available: number;
    /** Occupied as a whole percent of the rows that are not blocked. */
    occupancy: number;
};

function nightsOf(first: string, last: string, dates: string[]): string[] {
    return dates.filter((date) => date >= first && date <= last);
}

/**
 * Availability and occupancy for each date, from the rows, stays and blocks on screen. A night with no room yet
 * counts as sold, so Available drops by one for each such unit, whichever room it will get. It counts only when a
 * row of that room type is on screen. Display only: the server decides availability when it books.
 */
export function summarizeInventory(
    rooms: Room[],
    stays: Stay[],
    blocks: Block[],
    dates: string[],
): InventoryDay[] {
    const visible = new Set(rooms.map((room) => room.key));
    const occupied = new Set<string>();
    const blocked = new Set<string>();
    const shownTypes = new Set(rooms.map((room) => room.roomTypeId));
    /** Units with no room that night, by room type and date. */
    const unassigned = new Map<string, number>();

    for (const stay of stays) {
        for (const segment of stay.segments) {
            if (isUnassignedRow(segment.rowKey)) {
                const roomTypeId = unassignedRoomType(segment.rowKey);

                if (shownTypes.has(roomTypeId)) {
                    for (const date of nightsOf(
                        segment.firstNight,
                        segment.lastNight,
                        dates,
                    )) {
                        const key = `${roomTypeId}|${date}`;

                        unassigned.set(key, (unassigned.get(key) ?? 0) + 1);
                    }
                }

                continue;
            }

            if (!visible.has(segment.rowKey)) {
                continue;
            }

            for (const date of nightsOf(
                segment.firstNight,
                segment.lastNight,
                dates,
            )) {
                occupied.add(`${segment.rowKey}|${date}`);
            }
        }
    }

    for (const block of blocks) {
        for (const rowKey of blockRowKeys(block, rooms)) {
            for (const date of nightsOf(
                block.firstNight,
                block.lastNight,
                dates,
            )) {
                blocked.add(`${rowKey}|${date}`);
            }
        }
    }

    return dates.map((date) => {
        let occupiedCount = 0;
        let blockedCount = 0;

        for (const room of rooms) {
            const key = `${room.key}|${date}`;

            if (blocked.has(key)) {
                blockedCount += 1;
            } else if (occupied.has(key)) {
                occupiedCount += 1;
            }
        }

        for (const [key, count] of unassigned) {
            if (key.endsWith(`|${date}`)) {
                occupiedCount += count;
            }
        }

        const sellable = rooms.length - blockedCount;

        return {
            date,
            total: rooms.length,
            occupied: occupiedCount,
            blocked: blockedCount,
            available: sellable - occupiedCount,
            occupancy:
                sellable === 0
                    ? 0
                    : Math.round((occupiedCount / sellable) * 100),
        };
    });
}

/** The occupancy of what one kind of room type sells: whole rooms (Private rooms) or beds (Shared dorms), or all units. */
export type InventoryKind = {
    /** `all` counts every room and bed as one unit: the only row, or the Total row. */
    kind: 'all' | Room['sellUnit'];
    /** Rows of this kind on screen. */
    count: number;
    byDate: Map<string, InventoryDay>;
};

/** Whether the property sells both private rooms and shared dorms, so its occupancy can be split. */
export function sellsBothKinds(rooms: Room[]): boolean {
    return (
        rooms.some((room) => room.sellUnit === 'room') &&
        rooms.some((room) => room.sellUnit === 'bed')
    );
}

const KINDS_BY_MODE: Record<
    App.Enums.TimelineOccupancyRows,
    InventoryKind['kind'][]
> = {
    total: ['all'],
    split: ['room', 'bed'],
    both: ['all', 'room', 'bed'],
};

/**
 * The occupancy rows of the Timeline. A property that sells both rooms and beds gets the rows of `mode`: Total, Split
 * (Private rooms and Shared dorms) or Both, with Total first. Any other property gets one row. The property's rooms
 * decide which rows there are, so a filter never adds or removes one. The rows on screen decide the counts.
 */
export function inventoryByKind({
    rooms,
    visibleRooms,
    stays,
    blocks,
    dates,
    mode,
}: {
    rooms: Room[];
    visibleRooms: Room[];
    stays: Stay[];
    blocks: Block[];
    dates: string[];
    mode: App.Enums.TimelineOccupancyRows;
}): InventoryKind[] {
    const kinds = sellsBothKinds(rooms)
        ? KINDS_BY_MODE[mode]
        : ['all' as const];

    return kinds.map((kind) => {
        const shown =
            kind === 'all'
                ? visibleRooms
                : visibleRooms.filter((room) => room.sellUnit === kind);

        return {
            kind,
            count: shown.length,
            byDate: new Map(
                summarizeInventory(shown, stays, blocks, dates).map((day) => [
                    day.date,
                    day,
                ]),
            ),
        };
    });
}

/**
 * The rows in screen order. The Total row sits on the outer edge: first at the top, under the dates, and last at the
 * bottom, above the bottom edge.
 */
export function orderForPosition(
    kinds: InventoryKind[],
    position: App.Enums.OccupancyPosition,
): InventoryKind[] {
    if (position === 'top') {
        return kinds;
    }

    return [
        ...kinds.filter((kind) => kind.kind !== 'all'),
        ...kinds.filter((kind) => kind.kind === 'all'),
    ];
}
