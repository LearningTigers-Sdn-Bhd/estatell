import { cellsByKey, facilityCellKey } from './facility-rows';
import { blockRowKeys } from './project-bars';
import { isUnassignedRow } from './unassigned-lane';

type Room = App.Data.StayView.RoomRowData;
type Stay = App.Data.StayView.StayData;
type Block = App.Data.StayView.BlockData;
type Facility = App.Data.Facilities.FacilityTimelineRowData;
type FacilityCell = App.Data.Facilities.FacilityDayCellData;

/** What a folded row shows in its date cells. Bars folds nothing but a dorm. */
export type CellValue = 'bars' | 'occupancy' | 'availability';

export const CELL_VALUE_OPTIONS: { value: CellValue; label: string }[] = [
    { value: 'bars', label: 'Bars' },
    { value: 'occupancy', label: 'Occupancy' },
    { value: 'availability', label: 'Availability' },
];

/** One night of a row: what is used and what is still free. A row blocked that night counts neither. */
export type NightCount = { used: number; free: number; blocked: boolean };

const BLOCKED: NightCount = { used: 0, free: 0, blocked: true };

/** The key of the counted unit a room row belongs to: the room, or its dorm for a bed. */
export function unitKeyOf(room: Room): string {
    return room.bedId === null ? room.key : `dorm-${room.roomId}`;
}

/** The key of a facility or activity in the counts. */
export function facilityUnitKey(facilityId: number): string {
    return `facility-${facilityId}`;
}

function nightKey(rowKey: string, date: string): string {
    return `${rowKey}|${date}`;
}

/**
 * The Occupancy and Availability of every room, dorm and facility for each loaded date, in date order, by unit key.
 * A room counts 1 or 0, never guests. A dorm counts its beds, and leaves blocked beds out of both numbers. A facility
 * uses the most Confirmed at one time, the number its cell shows. Units with no room are not counted, and a day use
 * holds no night. Display only. See docs/18-front-desk/03-stay-view.md#cell-values.
 */
export function cellValues({
    rooms,
    stays,
    blocks,
    facilities,
    facilityCells,
    dates,
}: {
    rooms: Room[];
    stays: Stay[];
    blocks: Block[];
    facilities: Facility[];
    facilityCells: FacilityCell[];
    dates: string[];
}): Map<string, NightCount[]> {
    const shown = new Set(rooms.map((room) => room.key));
    const occupied = new Set<string>();
    const blocked = new Set<string>();

    for (const stay of stays) {
        for (const segment of stay.segments) {
            if (isUnassignedRow(segment.rowKey) || !shown.has(segment.rowKey)) {
                continue;
            }

            for (const date of dates) {
                if (date >= segment.firstNight && date <= segment.lastNight) {
                    occupied.add(nightKey(segment.rowKey, date));
                }
            }
        }
    }

    for (const block of blocks) {
        for (const rowKey of blockRowKeys(block, rooms)) {
            for (const date of dates) {
                if (date >= block.firstNight && date <= block.lastNight) {
                    blocked.add(nightKey(rowKey, date));
                }
            }
        }
    }

    const rowsByUnit = new Map<string, Room[]>();

    for (const room of rooms) {
        const key = unitKeyOf(room);

        rowsByUnit.set(key, [...(rowsByUnit.get(key) ?? []), room]);
    }

    const counts = new Map<string, NightCount[]>();

    for (const [unitKey, rows] of rowsByUnit) {
        counts.set(
            unitKey,
            dates.map((date) => {
                let used = 0;
                let free = 0;

                for (const row of rows) {
                    const key = nightKey(row.key, date);

                    if (blocked.has(key)) {
                        continue;
                    }

                    if (occupied.has(key)) {
                        used += 1;
                    } else {
                        free += 1;
                    }
                }

                return used + free === 0
                    ? BLOCKED
                    : { used, free, blocked: false };
            }),
        );
    }

    const cells = cellsByKey(facilityCells);

    for (const facility of facilities) {
        counts.set(
            facilityUnitKey(facility.id),
            dates.map((date) => {
                const used =
                    cells.get(facilityCellKey(facility.id, date))?.booked ?? 0;

                return {
                    used,
                    free: Math.max(0, facility.capacity - used),
                    blocked: false,
                };
            }),
        );
    }

    return counts;
}

/**
 * The totals of each room type or room group heading: the sum of its rooms and dorms on each date. Pass the rows
 * with no heading folded, so a folded heading keeps its total. A heading with no room (Unassigned, Activities,
 * Facilities) gets none. A heading whose every unit is blocked that night shows as blocked.
 */
export function headingTotals(
    rows: { kind: 'group' | 'row'; groupKey?: string; room?: Room | null }[],
    counts: Map<string, NightCount[]>,
    dates: string[],
): Map<string, NightCount[]> {
    const unitsByHeading = new Map<string, Set<string>>();
    let heading: string | null = null;

    for (const row of rows) {
        if (row.kind === 'group') {
            heading = row.groupKey ?? null;
        } else if (heading !== null && row.room) {
            const units = unitsByHeading.get(heading) ?? new Set<string>();

            units.add(unitKeyOf(row.room));
            unitsByHeading.set(heading, units);
        }
    }

    const totals = new Map<string, NightCount[]>();

    for (const [groupKey, units] of unitsByHeading) {
        totals.set(
            groupKey,
            dates.map((_, index) => {
                let used = 0;
                let free = 0;
                let open = false;

                for (const unit of units) {
                    const night = counts.get(unit)?.[index];

                    if (night && !night.blocked) {
                        used += night.used;
                        free += night.free;
                        open = true;
                    }
                }

                return open ? { used, free, blocked: false } : BLOCKED;
            }),
        );
    }

    return totals;
}

/**
 * The text of a count cell: the used or free number, or a dash when the row is blocked that night. A used count of 0
 * (Occupancy, or a folded dorm with Bars) is left blank, so the nights in use stand out. Availability keeps its 0.
 */
export function cellText(night: NightCount, value: CellValue): string {
    if (night.blocked) {
        return '–';
    }

    if (value === 'availability') {
        return String(night.free);
    }

    return night.used === 0 ? '' : String(night.used);
}
