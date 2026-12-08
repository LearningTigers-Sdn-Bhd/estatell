export type ReservationView = 'cards' | 'list';

export type StayFilter = {
    mode: 'default' | 'all' | 'custom';
    from: string | null;
    to: string | null;
};

export type ReservationFilters = {
    search: string;
    /** The tab: empty for All, `arrivals`, `departures` or `in_house`. */
    status: string;
    /** The ticked statuses of the Status filter (All tab only). Empty means every status. */
    statuses: string[];
    source: string;
    /** The Remarks filter: a remark kind, or empty for any. */
    remark: string;
    /** The mode of the Arrivals and Departures tabs: empty for To do, `all` for Everyone. */
    movement: string;
    stay: StayFilter;
};

export type ReservationQueryState = {
    filters: ReservationFilters;
    sort: string;
    view: ReservationView;
};

export const DEFAULT_SORT = 'arrival';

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
 * The URL query of the list for a state. Defaults are left out, so a clean URL means the default list.
 */
export function reservationQuery(state: ReservationQueryState): {
    filter?: Record<string, string>;
    sort?: string;
    view?: ReservationView;
} {
    const { filters } = state;
    const filter = Object.fromEntries(
        [
            ['search', filters.search],
            ['status', filters.status],
            ['statuses', filters.statuses.join(',')],
            ['source', filters.source],
            ['remark', filters.remark],
            ['movement', filters.movement],
            ['stay', stayValue(filters.stay) ?? ''],
        ].filter(([, value]) => value !== ''),
    );

    return {
        ...(Object.keys(filter).length > 0 ? { filter } : {}),
        ...(state.sort && state.sort !== DEFAULT_SORT
            ? { sort: state.sort }
            : {}),
        ...(state.view === 'list' ? { view: state.view } : {}),
    };
}

/** True when any filter differs from the default list. The tab counts as a filter. */
export function hasActiveFilters(filters: ReservationFilters): boolean {
    return (
        filters.search !== '' ||
        filters.status !== '' ||
        filters.statuses.length > 0 ||
        filters.source !== '' ||
        filters.remark !== '' ||
        filters.stay.mode !== 'default'
    );
}

/** True when Reset would change something: search, Status, source, remarks or stay differ from the default. The tab stays. */
export function canResetFilters(filters: ReservationFilters): boolean {
    return (
        filters.search !== '' ||
        filters.statuses.length > 0 ||
        filters.source !== '' ||
        filters.remark !== '' ||
        filters.stay.mode !== 'default'
    );
}

/**
 * The number on the Filters button: one for each filter in the filter row that differs from the default (Status,
 * source, remarks, stay). A filter the open tab hides is not counted: Status shows on All only, the stay dates not on Arrivals
 * and Departures. Search is in the toolbar, so it is not counted.
 */
export function activeFilterCount(
    filters: ReservationFilters,
    shown: { status: boolean; stay: boolean },
): number {
    return [
        shown.status && filters.statuses.length > 0,
        filters.source !== '',
        filters.remark !== '',
        shown.stay && filters.stay.mode !== 'default',
    ].filter(Boolean).length;
}

/** The state after Reset: search, Status, source, remarks and stay return to their defaults. The tab and its To do or Everyone mode stay. */
export function resetFilters(filters: ReservationFilters): ReservationFilters {
    return {
        search: '',
        status: filters.status,
        statuses: [],
        source: '',
        remark: '',
        movement: filters.movement,
        stay: { mode: 'default', from: null, to: null },
    };
}

/** The longest stay range an export takes, as on the server (`ReportKey::Reservations`). */
export const MAX_EXPORT_DAYS = 366;

function shiftDate(date: string, days: number): string {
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
 * The dates an export of the list sends, or why it cannot export. Arrivals and Departures export the business date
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
