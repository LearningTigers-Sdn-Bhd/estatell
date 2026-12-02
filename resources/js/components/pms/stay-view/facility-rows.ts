import type { NightCount } from './cell-values';

type Facility = App.Data.Facilities.FacilityTimelineRowData;
type Cell = App.Data.Facilities.FacilityDayCellData;

/** The keys of the Activities and Facilities headings, for `toggleCollapsed`. */
export const ACTIVITIES_GROUP = 'activities';
export const FACILITIES_GROUP = 'facilities';

const SECTIONS: {
    kind: App.Enums.FacilityKind;
    groupKey: string;
    title: string;
}[] = [
    { kind: 'activity', groupKey: ACTIVITIES_GROUP, title: 'Activities' },
    { kind: 'facility', groupKey: FACILITIES_GROUP, title: 'Facilities' },
];

/** A facility row of the Timeline grid. It has no room, so the room code skips it. */
export type FacilityRow = {
    key: string;
    kind: 'row';
    room: null;
    lane?: undefined;
    facility: Facility;
};

export type FacilityGroupRow = {
    key: string;
    kind: 'group';
    groupKey: string;
    title: string;
    roomTypeId: null;
    count: number;
    collapsed: boolean;
    facility?: undefined;
};

/**
 * The Activities and Facilities sections under the rooms, Activities first: a heading each, then its rows in the
 * order the server sends them. Each section folds on its own to its heading. A section with no rows is left out.
 * See docs/33-facilities/07-activities.md#timeline-view.
 */
export function buildFacilityRows(
    facilities: Facility[],
    collapsed: ReadonlySet<string>,
): (FacilityGroupRow | FacilityRow)[] {
    return SECTIONS.flatMap(({ kind, groupKey, title }) => {
        const members = facilities.filter((facility) => facility.kind === kind);

        if (members.length === 0) {
            return [];
        }

        const isCollapsed = collapsed.has(groupKey);
        const heading: FacilityGroupRow = {
            key: `group-${groupKey}`,
            kind: 'group',
            groupKey,
            title,
            roomTypeId: null,
            count: members.length,
            collapsed: isCollapsed,
        };

        return isCollapsed
            ? [heading]
            : [
                  heading,
                  ...members.map((facility): FacilityRow => ({
                      key: `facility-${facility.id}`,
                      kind: 'row',
                      room: null,
                      facility,
                  })),
              ];
    });
}

/** The key of a cell in the map from `cellsByKey`. */
export function facilityCellKey(facilityId: number, date: string): string {
    return `${facilityId}|${date}`;
}

export function cellsByKey(cells: Cell[]): Map<string, Cell> {
    return new Map(
        cells.map((cell) => [
            facilityCellKey(cell.facilityId, cell.date),
            cell,
        ]),
    );
}

export type FacilityCellView = {
    /** The number on the day's bar: the most booked at one time. Null when no one is booked, and the cell has no bar. */
    count: number | null;
    /** The bar title, for the pointer and screen readers. */
    title: string;
    full: boolean;
    /** Every booking that day is Tentative: the bar is hatched and muted, and counts the Tentative bookings. */
    tentative: boolean;
};

/**
 * The day's bar of a facility row with Cell value Bars: how many are booked at the busiest time, with "Full" when it
 * reaches How many. Only Confirmed bookings count, like the clash check, so a day whose bookings are all Tentative
 * counts its Tentative bookings instead. See docs/33-facilities/05-timeline-and-report.md.
 */
export function facilityCellView(
    facility: Facility,
    cell: Cell | undefined,
): FacilityCellView {
    const bookings = cell?.bookings ?? 0;

    if (!cell || bookings === 0) {
        return { count: null, title: 'Free', full: false, tentative: false };
    }

    const tentative = cell.tentative === bookings;
    const held = cell.tentative > 0 ? ` · ${cell.tentative} tentative` : '';

    return {
        count: tentative ? cell.tentative : cell.booked,
        title: tentative
            ? `${cell.tentative} tentative ${cell.tentative === 1 ? 'booking' : 'bookings'}`
            : `${cell.booked} of ${facility.capacity} ${facility.unit} booked at the busiest time${held}`,
        full: cell.full,
        tentative,
    };
}

/**
 * The number an activity or facility cell shows with Occupancy or Availability. Occupancy is the most booked at one
 * time, left blank when no one is booked. Availability is what is left of How many, with a warning when none is.
 */
export function facilityCellNumber(
    value: 'occupancy' | 'availability',
    night: NightCount | undefined,
): { text: string; warning: boolean } {
    if (!night) {
        return { text: '', warning: false };
    }

    if (value === 'occupancy') {
        return {
            text: night.used > 0 ? String(night.used) : '',
            warning: false,
        };
    }

    return { text: String(night.free), warning: night.free === 0 };
}
