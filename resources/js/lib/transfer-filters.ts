/**
 * The filters and sort of the Transfers List tab. They run on the loaded transfers (no request) and live in the URL, so
 * a link or a reload keeps them and the Transfer manifest export prints the same transfers in the same order.
 * See docs/24-transportation/09-transfers-page.md#filters-and-sort.
 */

export type TransferSort =
    | 'time'
    | 'driver'
    | 'guide'
    | 'vehicle'
    | 'route'
    | 'destination';

export const TRANSFER_SORTS: { value: TransferSort; label: string }[] = [
    { value: 'time', label: 'Time' },
    { value: 'driver', label: 'Driver' },
    { value: 'guide', label: 'Guide' },
    { value: 'vehicle', label: 'Vehicle' },
    { value: 'route', label: 'Route' },
    { value: 'destination', label: 'Destination' },
];

export type TimeOfDay = 'morning' | 'afternoon' | 'evening';

export const TIMES_OF_DAY: { value: TimeOfDay; label: string }[] = [
    { value: 'morning', label: 'Morning, before 12:00' },
    { value: 'afternoon', label: 'Afternoon, 12:00 to 17:59' },
    { value: 'evening', label: 'Evening, from 18:00' },
];

/** The filter value of a transfer with no driver, guide or van. */
export const NONE = 'none';

export type TransferFilters = {
    times: TimeOfDay[];
    /** Crew ids as text, or `NONE`. */
    drivers: string[];
    guides: string[];
    /** Vehicle ids as text, or `NONE`. */
    vehicles: string[];
    /** Route names. */
    routes: string[];
    destinations: string[];
};

/** The URL name of each filter, sent as `driver[]=3`. */
const PARAMS: Record<keyof TransferFilters, string> = {
    times: 'time',
    drivers: 'driver',
    guides: 'guide',
    vehicles: 'vehicle',
    routes: 'route',
    destinations: 'destination',
};

export const NO_FILTERS: TransferFilters = {
    times: [],
    drivers: [],
    guides: [],
    vehicles: [],
    routes: [],
    destinations: [],
};

export function timeOfDay(time: string): TimeOfDay {
    if (time < '12:00') {
        return 'morning';
    }

    return time < '18:00' ? 'afternoon' : 'evening';
}

/** The filters and sort in a URL's query. Unknown times and sorts are dropped. */
export function readTransferFilters(search: URLSearchParams): {
    filters: TransferFilters;
    sort: TransferSort;
} {
    const read = (key: keyof TransferFilters) => [
        ...new Set(
            search.getAll(`${PARAMS[key]}[]`).filter((value) => value !== ''),
        ),
    ];
    const sort = search.get('sort');

    return {
        filters: {
            times: read('times').filter((value): value is TimeOfDay =>
                TIMES_OF_DAY.some((time) => time.value === value),
            ),
            drivers: read('drivers'),
            guides: read('guides'),
            vehicles: read('vehicles'),
            routes: read('routes'),
            destinations: read('destinations'),
        },
        sort: TRANSFER_SORTS.some((item) => item.value === sort)
            ? (sort as TransferSort)
            : 'time',
    };
}

/** Puts the filters and sort in the URL's query, leaving out the empty ones and the default sort. */
export function writeTransferFilters(
    target: URL,
    filters: TransferFilters,
    sort: TransferSort,
): URL {
    for (const key of Object.keys(PARAMS) as (keyof TransferFilters)[]) {
        target.searchParams.delete(`${PARAMS[key]}[]`);

        for (const value of filters[key]) {
            target.searchParams.append(`${PARAMS[key]}[]`, value);
        }
    }

    if (sort === 'time') {
        target.searchParams.delete('sort');
    } else {
        target.searchParams.set('sort', sort);
    }

    return target;
}

export function hasFilters(filters: TransferFilters): boolean {
    return Object.values(filters).some((values) => values.length > 0);
}

export type FilterTransfer = {
    pickupTime: string;
    driverId: number | null;
    guideId: number | null;
    vehicleId: number | null;
    routeName: string;
    destination: string;
};

const idValue = (id: number | null) => (id === null ? NONE : String(id));

/** Whether a transfer passes every filter that has a value ticked. */
export function matchesFilters(
    transfer: FilterTransfer,
    filters: TransferFilters,
): boolean {
    const passes = (picked: string[], value: string) =>
        picked.length === 0 || picked.includes(value);

    return (
        passes(filters.times, timeOfDay(transfer.pickupTime)) &&
        passes(filters.drivers, idValue(transfer.driverId)) &&
        passes(filters.guides, idValue(transfer.guideId)) &&
        passes(filters.vehicles, idValue(transfer.vehicleId)) &&
        passes(filters.routes, transfer.routeName) &&
        passes(filters.destinations, transfer.destination)
    );
}

/**
 * Whether a van job shows under the filters. A job has no guests, so it has no guide, route or destination: any of those
 * filters hides it. Time, driver and van filter it by its leave time, driver and van.
 */
export function jobMatchesFilters(
    job: {
        leavesAt: string;
        driverId: number | null;
        vehicleId: number | null;
    },
    filters: TransferFilters,
): boolean {
    const passes = (picked: string[], value: string) =>
        picked.length === 0 || picked.includes(value);

    return (
        filters.guides.length === 0 &&
        filters.routes.length === 0 &&
        filters.destinations.length === 0 &&
        passes(filters.times, timeOfDay(job.leavesAt)) &&
        passes(filters.drivers, idValue(job.driverId)) &&
        passes(filters.vehicles, idValue(job.vehicleId))
    );
}

/** What a van run is sorted on. A null name sorts after every name. */
export type SortValues = {
    key: string;
    pickupTime: string;
    driver: string | null;
    guide: string | null;
    vehicle: string | null;
    route: string;
    destination: string;
};

const compareNames = (a: string | null, b: string | null) => {
    if (a === b) {
        return 0;
    }

    if (a === null || b === null) {
        return a === null ? 1 : -1;
    }

    return a.localeCompare(b, undefined, { sensitivity: 'base' });
};

/**
 * The van runs in the order of the sort: by the picked value, then by pick-up time, then by run. Sorting by time is
 * pick-up time, then run.
 */
export function sortRuns<T>(
    runs: T[],
    sort: TransferSort,
    valuesOf: (run: T) => SortValues,
): T[] {
    return [...runs].sort((first, second) => {
        const a = valuesOf(first);
        const b = valuesOf(second);
        const byName = sort === 'time' ? 0 : compareNames(a[sort], b[sort]);

        return (
            byName ||
            a.pickupTime.localeCompare(b.pickupTime) ||
            Number(a.key) - Number(b.key)
        );
    });
}

/** The items by date (`Y-m-d`), the dates in order, keeping the order of the items within a date. */
export function byDate<T extends { date: string }>(
    items: T[],
): [string, T[]][] {
    const days = new Map<string, T[]>();

    for (const item of items) {
        days.set(item.date, [...(days.get(item.date) ?? []), item]);
    }

    return [...days].sort(([a], [b]) => a.localeCompare(b));
}
