export type ReservationView = 'cards' | 'list';

export type ReservationGrouping = App.Enums.ReservationGrouping;

/** A Group by field, from the server. `listsRooms` is a room field: the list then has one row per room. */
export type GroupingOption = {
    value: ReservationGrouping;
    label: string;
    listsRooms: boolean;
};

export type StayFilter = {
    mode: 'default' | 'all' | 'custom';
    from: string | null;
    to: string | null;
};

export type ReservationFilters = {
    search: string;
    /** The open view: a built-in key (`all`, `arrivals`, `diet`, …) or a custom view id. */
    tab: string;
    /** The ticked statuses of the Status filter (All rule only). Empty means every status. */
    statuses: string[];
    /** The ticked booking source ids: a reservation from any of them. Empty means every source. */
    sources: string[];
    /** The ticked company ids, sales person ids and market segment ids. Empty means every reservation. */
    companies: string[];
    salesPeople: string[];
    marketSegments: string[];
    /** The ticked kinds of the Remarks filter: a reservation with any of them. Empty means every reservation. */
    remarks: string[];
    /** The mode of the Arrivals and Departures tabs: empty for To do, `all` for Everyone. */
    movement: string;
    /** The day picked for the Arrivals and Departures views, or empty for the view's own day. */
    day: string;
    stay: StayFilter;
};

/** The tick lists every view shows, and the name of each in the URL. */
const PICK_FILTERS = {
    sources: 'source',
    companies: 'company',
    salesPeople: 'sales_person',
    marketSegments: 'segment',
    remarks: 'remark',
} as const;

type PickFilter = keyof typeof PICK_FILTERS;

const PICK_KEYS = Object.keys(PICK_FILTERS) as PickFilter[];

/**
 * The values of the open saved view: the filters, sort and grouping it opens with. The URL keeps only what differs from them.
 */
export type ViewDefaults = Pick<
    App.Data.Reservations.ReservationViewData,
    'statuses' | PickFilter | 'movement' | 'sort' | 'groupBy'
>;

/** The values of a view with no filters, sorted by arrival: the All view. */
export const NO_VIEW_DEFAULTS: ViewDefaults = {
    statuses: [],
    sources: [],
    companies: [],
    salesPeople: [],
    marketSegments: [],
    remarks: [],
    movement: '',
    sort: 'arrival',
    groupBy: 'none',
};

export type ReservationQueryState = {
    filters: ReservationFilters;
    sort: string;
    view: ReservationView;
    /** The field that heads the list. Default: the open view's. */
    groupBy?: ReservationGrouping;
    /** The open view's values. Default: none, as on the All view. */
    defaults?: ViewDefaults;
};

/** A filter cleared where the open view sets one, as on the server (`ReservationDirectory::ANY`). */
export const ANY = 'any';

/** True when two filter lists tick the same values, in any order. */
function sameTicks(a: string[], b: string[]): boolean {
    return a.length === b.length && a.every((value) => b.includes(value));
}

/** The URL value of a tick list: nothing when it matches the view, `any` when nothing is ticked where the view ticks one. */
function ticksDiffer(ticked: string[], viewTicked: string[]): string {
    if (sameTicks(ticked, viewTicked)) {
        return '';
    }

    return ticked.length === 0 ? ANY : ticked.join(',');
}

/** The field of a sort value: `-arrival` and `arrival` are both `arrival`. */
export function sortField(sort: string): string {
    return sort.startsWith('-') ? sort.slice(1) : sort;
}

/** True when the sort runs the second way: latest, highest or Z first. */
export function isDescending(sort: string): boolean {
    return sort.startsWith('-');
}

/** The sort value of a field and a direction. */
export function sortValue(field: string, descending: boolean): string {
    return descending ? `-${field}` : field;
}

/** The `filter[stay]` value of a stay range: `from_to`, where an open end is left empty. */
export function stayValue(stay: StayFilter): string | undefined {
    if (stay.mode === 'default') {
        return undefined;
    }

    if (stay.mode === 'all') {
        return 'all';
    }

    return `${stay.from ?? ''}_${stay.to ?? ''}`;
}

/**
 * The URL query of the list for a state. Only what differs from the open view is kept, so a clean URL means the view
 * as saved. The All view adds no `filter[tab]`.
 */
export function reservationQuery(state: ReservationQueryState): {
    filter?: Record<string, string>;
    sort?: string;
    group_by?: ReservationGrouping;
    view?: ReservationView;
} {
    const { filters } = state;
    const defaults = state.defaults ?? NO_VIEW_DEFAULTS;
    const movement =
        filters.movement === defaults.movement
            ? ''
            : filters.movement === ''
              ? 'todo'
              : filters.movement;
    const filter = Object.fromEntries(
        [
            ['tab', filters.tab === 'all' ? '' : filters.tab],
            ['search', filters.search],
            ['statuses', ticksDiffer(filters.statuses, defaults.statuses)],
            ...PICK_KEYS.map((key) => [
                PICK_FILTERS[key],
                ticksDiffer(filters[key], defaults[key]),
            ]),
            ['movement', movement],
            ['day', filters.day],
            ['stay', stayValue(filters.stay) ?? ''],
        ].filter(([, value]) => value !== ''),
    );

    return {
        ...(Object.keys(filter).length > 0 ? { filter } : {}),
        ...(state.sort && state.sort !== defaults.sort
            ? { sort: state.sort }
            : {}),
        ...(state.groupBy && state.groupBy !== defaults.groupBy
            ? { group_by: state.groupBy }
            : {}),
        ...(state.view === 'list' ? { view: state.view } : {}),
    };
}

/**
 * The query of another view's tab: what the open page changed from its view, Status filter aside, which belongs to
 * the open view. The server counts each tab the same way.
 */
export function tabQuery(
    state: ReservationQueryState,
    tab: string,
): ReturnType<typeof reservationQuery> {
    const { filter = {}, ...rest } = reservationQuery(state);
    const { statuses: _statuses, tab: _tab, ...kept } = filter;
    const next = tab === 'all' ? kept : { ...kept, tab };

    return {
        ...rest,
        ...(Object.keys(next).length > 0 ? { filter: next } : {}),
    };
}

/** True when the list shows anything but the All view as saved. The view counts as a filter. */
export function hasActiveFilters(
    filters: ReservationFilters,
    defaults: ViewDefaults = NO_VIEW_DEFAULTS,
): boolean {
    return (
        filters.tab !== 'all' ||
        filters.search !== '' ||
        differsFromView(filters, defaults.sort, defaults)
    );
}

/**
 * True when the screen has something a view can save: Status, another tick list, dates, the sort, the grouping, or To do or Everyone
 * differs from the open view. The dates are the day on Arrivals and Departures (`isMovement`) and the stay dates on the
 * other views. Search is never saved.
 */
export function differsFromView(
    filters: ReservationFilters,
    sort: string,
    defaults: ViewDefaults = NO_VIEW_DEFAULTS,
    isMovement = false,
    groupBy: ReservationGrouping = defaults.groupBy,
): boolean {
    return (
        !sameTicks(filters.statuses, defaults.statuses) ||
        PICK_KEYS.some((key) => !sameTicks(filters[key], defaults[key])) ||
        sort !== defaults.sort ||
        groupBy !== defaults.groupBy ||
        (isMovement
            ? filters.day !== '' || filters.movement !== defaults.movement
            : filters.stay.mode !== 'default')
    );
}

/**
 * The number on the Filters button: one for each filter in the filter row that differs from the open view (Status,
 * the other tick lists, stay). A filter the open view hides is not counted: Status shows on the All rule only, and
 * Arrivals and Departures show a day in place of the stay dates. Search is in the toolbar, so it is not counted.
 */
export function activeFilterCount(
    filters: ReservationFilters,
    shown: { status: boolean; stay: boolean },
    defaults: ViewDefaults = NO_VIEW_DEFAULTS,
): number {
    return [
        shown.status && !sameTicks(filters.statuses, defaults.statuses),
        ...PICK_KEYS.map((key) => !sameTicks(filters[key], defaults[key])),
        shown.stay ? filters.stay.mode !== 'default' : filters.day !== '',
    ].filter(Boolean).length;
}

/** The filters after Reset: the open view as saved, with no search. */
export function resetFilters(
    filters: ReservationFilters,
    defaults: ViewDefaults = NO_VIEW_DEFAULTS,
): ReservationFilters {
    return {
        search: '',
        tab: filters.tab,
        statuses: defaults.statuses,
        sources: defaults.sources,
        companies: defaults.companies,
        salesPeople: defaults.salesPeople,
        marketSegments: defaults.marketSegments,
        remarks: defaults.remarks,
        movement: defaults.movement,
        day: '',
        stay: { mode: 'default', from: null, to: null },
    };
}

/** The longest stay range an export takes, as on the server (`ReportKey::Reservations`). */
export const MAX_EXPORT_DAYS = 366;

/** The date `days` after a date, `Y-m-d`. */
export function shiftDate(date: string, days: number): string {
    const shifted = new Date(`${date}T00:00:00Z`);
    shifted.setUTCDate(shifted.getUTCDate() + days);

    return shifted.toISOString().slice(0, 10);
}

function daysBetween(from: string, to: string): number {
    return (
        (Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) /
        86_400_000
    );
}

/**
 * The dates an export of the list sends, or why it cannot export. Arrivals and Departures export their one day
 * (`movementDate`). All dates cannot export. An open end becomes 366 days from the other end. A range longer than 366
 * days cannot export.
 */
export function exportRange(
    filters: ReservationFilters,
    movementDate: string | null,
): { from: string; to: string } | { blocked: string } {
    if (movementDate !== null) {
        return { from: movementDate, to: movementDate };
    }

    const { from, to } = filters.stay;

    if (filters.stay.mode === 'all' || (from === null && to === null)) {
        return {
            blocked: 'Pick stay dates to export. All dates cannot be exported.',
        };
    }

    const start = from ?? shiftDate(to as string, -(MAX_EXPORT_DAYS - 1));
    const end = to ?? shiftDate(start, MAX_EXPORT_DAYS - 1);

    if (daysBetween(start, end) + 1 > MAX_EXPORT_DAYS) {
        return { blocked: `Pick at most ${MAX_EXPORT_DAYS} days to export.` };
    }

    return { from: start, to: end };
}
