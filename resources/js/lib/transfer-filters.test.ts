import { expect, test } from 'vite-plus/test';
import {
    NO_FILTERS,
    NONE,
    byDate,
    hasFilters,
    jobMatchesFilters,
    matchesFilters,
    readTransferFilters,
    sortRuns,
    timeMatches,
    timeOfDay,
    writeTransferFilters,
} from './transfer-filters';
import type { SortValues } from './transfer-filters';

const transfer = {
    direction: 'in' as const,
    pickupTime: '09:30',
    driverId: 3,
    guideId: null,
    vehicleId: 7,
    routeName: 'Sandakan to Kinabatangan',
    destination: 'Lembah Hijau',
};

test('a pick-up time falls in the morning, afternoon or evening', () => {
    expect(timeOfDay('11:59')).toBe('morning');
    expect(timeOfDay('12:00')).toBe('afternoon');
    expect(timeOfDay('17:59')).toBe('afternoon');
    expect(timeOfDay('18:00')).toBe('evening');
});

test('a transfer passes when every ticked filter holds its value, and No guide matches a transfer with none', () => {
    expect(matchesFilters(transfer, NO_FILTERS)).toBe(true);
    expect(
        matchesFilters(transfer, {
            ...NO_FILTERS,
            times: ['morning'],
            drivers: ['3', '4'],
            guides: [NONE],
            vehicles: ['7'],
            routes: ['Sandakan to Kinabatangan'],
            destinations: ['Lembah Hijau'],
        }),
    ).toBe(true);
    expect(matchesFilters(transfer, { ...NO_FILTERS, drivers: ['4'] })).toBe(
        false,
    );
    expect(
        matchesFilters(transfer, { ...NO_FILTERS, times: ['evening'] }),
    ).toBe(false);
    expect(matchesFilters(transfer, { ...NO_FILTERS, guides: ['2'] })).toBe(
        false,
    );
});

test('the filters and sort go into the URL and come back, leaving out the empty ones and the default sort', () => {
    const filters = {
        ...NO_FILTERS,
        types: ['in' as const, 'activity' as const],
        timeFrom: '08:00',
        drivers: ['3', NONE],
        destinations: ['Sandakan (hotel or airport)'],
    };
    const url = writeTransferFilters(
        new URL(
            'https://estatell.test/p/ES1/transfers?date=2026-10-14&sort=route',
        ),
        filters,
        'driver',
    );

    expect(url.searchParams.get('date')).toBe('2026-10-14');
    expect(url.searchParams.get('sort')).toBe('driver');
    expect(url.searchParams.has('route[]')).toBe(false);
    expect(url.searchParams.get('time_from')).toBe('08:00');
    expect(url.searchParams.has('time_to')).toBe(false);
    expect(readTransferFilters(url.searchParams)).toEqual({
        filters,
        sort: 'driver',
    });

    writeTransferFilters(url, NO_FILTERS, 'time');
    expect(url.search).toBe('?date=2026-10-14');
    expect(hasFilters(readTransferFilters(url.searchParams).filters)).toBe(
        false,
    );
});

test('an unknown type, time, custom time or sort in the URL is dropped', () => {
    expect(
        readTransferFilters(
            new URLSearchParams(
                'type[]=boat&time[]=noon&time_from=25:00&time_to=9am&sort=colour',
            ),
        ),
    ).toEqual({ filters: NO_FILTERS, sort: 'time' });
});

test('filters sent back by the server as `driver[0]=3` read the same, and are written back as `driver[]`', () => {
    const url = new URL(
        'https://estatell.test/p/ES1/transfers?driver%5B0%5D=3&driver%5B1%5D=none&type%5B0%5D=activity',
    );

    expect(readTransferFilters(url.searchParams).filters).toEqual({
        ...NO_FILTERS,
        drivers: ['3', NONE],
        types: ['activity'],
    });

    writeTransferFilters(url, { ...NO_FILTERS, drivers: ['4'] }, 'time');
    expect(url.search).toBe('?driver%5B%5D=4');
});

test('Type keeps transfers in, transfers out, activity trips or van jobs', () => {
    const job = { leavesAt: '09:00', driverId: 3, vehicleId: 7 };

    expect(matchesFilters(transfer, { ...NO_FILTERS, types: ['in'] })).toBe(
        true,
    );
    expect(
        matchesFilters(transfer, { ...NO_FILTERS, types: ['out', 'activity'] }),
    ).toBe(false);
    expect(
        matchesFilters(
            { ...transfer, direction: 'activity' },
            { ...NO_FILTERS, types: ['activity'] },
        ),
    ).toBe(true);
    expect(jobMatchesFilters(job, { ...NO_FILTERS, types: ['job'] })).toBe(
        true,
    );
    expect(jobMatchesFilters(job, { ...NO_FILTERS, types: ['in'] })).toBe(
        false,
    );
});

test('a custom time range includes both ends, can be open at one end, and adds to the ticked times of day', () => {
    const at = (pickupTime: string, filters: Partial<typeof NO_FILTERS>) =>
        matchesFilters(
            { ...transfer, pickupTime },
            { ...NO_FILTERS, ...filters },
        );

    expect(at('08:00', { timeFrom: '08:00', timeTo: '10:00' })).toBe(true);
    expect(at('10:00', { timeFrom: '08:00', timeTo: '10:00' })).toBe(true);
    expect(at('10:01', { timeFrom: '08:00', timeTo: '10:00' })).toBe(false);
    expect(at('07:59:00', { timeFrom: '08:00' })).toBe(false);
    expect(at('23:30', { timeFrom: '08:00' })).toBe(true);
    expect(at('06:00', { timeTo: '07:00' })).toBe(true);
    expect(
        at('19:00', { timeFrom: '08:00', timeTo: '10:00', times: ['evening'] }),
    ).toBe(true);
    expect(
        timeMatches('13:00', {
            ...NO_FILTERS,
            timeFrom: '08:00',
            timeTo: '10:00',
            times: ['evening'],
        }),
    ).toBe(false);
});

const run = (
    key: string,
    pickupTime: string,
    values: Partial<SortValues> = {},
): SortValues => ({
    key,
    pickupTime,
    driver: null,
    guide: null,
    vehicle: null,
    route: 'Route',
    destination: 'Lodge',
    ...values,
});

test('runs sort by the picked name, with no name last, then by pick-up time and run', () => {
    const runs = [
        run('1', '10:00', { driver: 'Rosli' }),
        run('2', '08:00'),
        run('3', '09:00', { driver: 'azlan' }),
        run('4', '07:00', { driver: 'Rosli' }),
    ];
    const keys = (sorted: SortValues[]) => sorted.map((item) => item.key);

    expect(keys(sortRuns(runs, 'driver', (item) => item))).toEqual([
        '3',
        '4',
        '1',
        '2',
    ]);
    expect(keys(sortRuns(runs, 'time', (item) => item))).toEqual([
        '4',
        '2',
        '3',
        '1',
    ]);
});

test('items group by date in date order, keeping their order within a date', () => {
    expect(
        byDate([
            { date: '2026-10-15', id: 1 },
            { date: '2026-10-14', id: 2 },
            { date: '2026-10-15', id: 3 },
        ]),
    ).toEqual([
        ['2026-10-14', [{ date: '2026-10-14', id: 2 }]],
        [
            '2026-10-15',
            [
                { date: '2026-10-15', id: 1 },
                { date: '2026-10-15', id: 3 },
            ],
        ],
    ]);
});

test('a van job follows the time, driver and van filters, and a guide, route or destination filter hides it', () => {
    const job = { leavesAt: '14:00', driverId: 3, vehicleId: null };

    expect(jobMatchesFilters(job, NO_FILTERS)).toBe(true);
    expect(
        jobMatchesFilters(job, {
            ...NO_FILTERS,
            times: ['afternoon'],
            drivers: ['3'],
            vehicles: [NONE],
        }),
    ).toBe(true);
    expect(jobMatchesFilters(job, { ...NO_FILTERS, vehicles: ['7'] })).toBe(
        false,
    );
    expect(jobMatchesFilters(job, { ...NO_FILTERS, guides: [NONE] })).toBe(
        false,
    );
});
