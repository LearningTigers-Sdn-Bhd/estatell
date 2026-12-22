import { expect, test } from 'vite-plus/test';
import {
    buildRows,
    cellFlags,
    fitMarkers,
    layoutMarketDates,
    formatAmount,
    activePreset,
    addDays,
    presetRange,
    rangeContains,
    rangeLength,
    shiftRange,
    todayRange,
    planNote,
    planOptions,
    stayLimit,
    toggleCollapsed,
    indexAvailability,
    occupancyOn,
} from './calendar-model';

type RoomType = App.Data.Rates.RateCalendarRoomTypeData;
type Cell = App.Data.Rates.RateCalendarCellData;

const cell = (overrides: Partial<Cell> = {}): Cell => ({
    date: '2026-10-05',
    amount: '180.00',
    minStay: null,
    maxStay: null,
    closedToArrival: false,
    closedToDeparture: false,
    stopSell: false,
    occupancy: [],
    arrivalNotAllowed: false,
    hours: [],
    ...overrides,
});

const plan = (id: number, name: string) => ({
    id,
    name,
    pricingBasis: 'per_room' as const,
    derived: false,
    followsId: null,
    followsName: null,
    derivation: null,
    derivationValue: null,
    fixedNights: null,
    packageUnit: null,
    inclusions: [],
    cells: [],
});

const roomTypes: RoomType[] = [
    {
        id: 1,
        name: 'Deluxe',
        baseOccupancy: 2,
        maxAdults: 3,
        plans: [plan(10, 'Basic'), plan(11, 'Breakfast')],
        availability: [],
    },
    {
        id: 2,
        name: 'Suite',
        baseOccupancy: 2,
        maxAdults: 3,
        plans: [plan(10, 'Basic')],
        availability: [],
    },
];

test('builds a heading and a row for each plan', () => {
    const rows = buildRows(roomTypes, { roomTypeId: '', ratePlanId: '' });

    expect(rows.map((row) => row.key)).toEqual([
        'group-1',
        'row-1-10',
        'row-1-11',
        'group-2',
        'row-2-10',
    ]);
});

test('leaves out room types and plans the filters exclude', () => {
    expect(
        buildRows(roomTypes, { roomTypeId: '2', ratePlanId: '' }).map(
            (row) => row.key,
        ),
    ).toEqual(['group-2', 'row-2-10']);
    expect(
        buildRows(roomTypes, { roomTypeId: '', ratePlanId: '11' }).map(
            (row) => row.key,
        ),
    ).toEqual(['group-1', 'row-1-11']);
    expect(buildRows(roomTypes, { roomTypeId: '2', ratePlanId: '11' })).toEqual(
        [],
    );
});

test('lists each plan once for the plan filter', () => {
    expect(planOptions(roomTypes)).toEqual([
        { value: '10', label: 'Basic' },
        { value: '11', label: 'Breakfast' },
    ]);
});

test('lists restriction flags in a fixed order', () => {
    expect(cellFlags(cell())).toEqual([]);
    expect(
        cellFlags(cell({ closedToDeparture: true, stopSell: true })),
    ).toEqual(['stop-sell', 'closed-departure']);
});

test('describes stay limits', () => {
    expect(stayLimit(cell())).toBeNull();
    expect(stayLimit(cell({ minStay: 2 }))).toBe('Min 2');
    expect(stayLimit(cell({ maxStay: 7 }))).toBe('Max 7');
    expect(stayLimit(cell({ minStay: 2, maxStay: 5 }))).toBe('2-5 nights');
});

test('counts the restrictions that do not fit in a cell', () => {
    const fit = (overrides: Partial<Cell>, width: number) => {
        const { shown, hidden } = fitMarkers(cell(overrides), width);

        return [shown.map((marker) => marker.key), hidden];
    };
    const closed = { closedToArrival: true, closedToDeparture: true };

    expect(fit({}, 72)).toEqual([[], 0]);
    expect(fit(closed, 72)).toEqual([
        ['closed-arrival', 'closed-departure'],
        0,
    ]);
    expect(fit({ ...closed, minStay: 2 }, 72)).toEqual([['closed-arrival'], 2]);
    expect(fit({ ...closed, minStay: 2 }, 88)).toEqual([
        ['closed-arrival', 'closed-departure'],
        1,
    ]);
    expect(fit({ closedToArrival: true, minStay: 2 }, 72)).toEqual([
        ['closed-arrival', 'stay-limit'],
        0,
    ]);
});

test('a cell always shows its first restriction', () => {
    const { shown, hidden } = fitMarkers(
        cell({ minStay: 10, maxStay: 30 }),
        72,
    );

    expect(shown.map((marker) => marker.text)).toEqual(['10-30 nights']);
    expect(hidden).toBe(0);
});

test('formats prices without trailing zeros', () => {
    expect(formatAmount('180.00')).toBe('180');
    expect(formatAmount('180.50')).toBe('180.5');
    expect(formatAmount('1234.00')).toBe('1,234');
    expect(formatAmount(null)).toBe('');
});

test('adds days across month and year ends', () => {
    expect(addDays('2026-10-31', 1)).toBe('2026-11-01');
    expect(addDays('2026-12-31', 1)).toBe('2027-01-01');
    expect(addDays('2026-03-01', -1)).toBe('2026-02-28');
    expect(addDays('2028-03-01', -1)).toBe('2028-02-29');
});

test('counts the dates in a range', () => {
    expect(rangeLength({ from: '2026-10-05', to: '2026-10-05' })).toBe(1);
    expect(rangeLength({ from: '2026-10-05', to: '2026-10-18' })).toBe(14);
    expect(rangeLength({ from: '2026-10-01', to: '2026-10-31' })).toBe(31);
});

test('builds preset ranges', () => {
    expect(presetRange(14, '2026-10-05')).toEqual({
        from: '2026-10-05',
        to: '2026-10-18',
    });
    expect(presetRange(21, '2026-10-05')).toEqual({
        from: '2026-10-05',
        to: '2026-10-25',
    });
    expect(presetRange('month', '2026-10-15')).toEqual({
        from: '2026-10-01',
        to: '2026-10-31',
    });
    expect(presetRange('month', '2028-02-10')).toEqual({
        from: '2028-02-01',
        to: '2028-02-29',
    });
});

test('finds the active preset', () => {
    expect(activePreset({ from: '2026-10-05', to: '2026-10-18' })).toBe(14);
    expect(activePreset({ from: '2026-10-05', to: '2026-10-25' })).toBe(21);
    expect(activePreset({ from: '2026-10-01', to: '2026-10-31' })).toBe(
        'month',
    );
    expect(activePreset({ from: '2026-10-05', to: '2026-10-09' })).toBeNull();
});

test('steps a range by its length, or by a month for a month range', () => {
    expect(shiftRange({ from: '2026-10-05', to: '2026-10-18' }, 1)).toEqual({
        from: '2026-10-19',
        to: '2026-11-01',
    });
    expect(shiftRange({ from: '2026-10-05', to: '2026-10-18' }, -1)).toEqual({
        from: '2026-09-21',
        to: '2026-10-04',
    });
    expect(shiftRange({ from: '2026-10-01', to: '2026-10-31' }, 1)).toEqual({
        from: '2026-11-01',
        to: '2026-11-30',
    });
    expect(shiftRange({ from: '2026-01-01', to: '2026-01-31' }, -1)).toEqual({
        from: '2025-12-01',
        to: '2025-12-31',
    });
});

test('starts the range today, keeping its length', () => {
    expect(
        todayRange('2026-10-20', { from: '2026-10-05', to: '2026-10-25' }),
    ).toEqual({ from: '2026-10-20', to: '2026-11-09' });
    expect(
        todayRange('2026-10-20', { from: '2026-09-01', to: '2026-09-30' }),
    ).toEqual({ from: '2026-10-01', to: '2026-10-31' });
    expect(
        todayRange('2026-10-20', { from: '2026-08-01', to: '2026-10-31' }),
    ).toEqual({ from: '2026-10-20', to: '2026-12-20' });
});

test('checks whether a date is in a range', () => {
    const range = { from: '2026-10-05', to: '2026-10-18' };

    expect(rangeContains(range, '2026-10-05')).toBe(true);
    expect(rangeContains(range, '2026-10-18')).toBe(true);
    expect(rangeContains(range, '2026-10-19')).toBe(false);
});

test('a collapsed room type keeps its heading and drops its plan rows', () => {
    const rows = buildRows(
        roomTypes,
        { roomTypeId: '', ratePlanId: '' },
        new Set([1]),
    );

    expect(rows.map((row) => row.key)).toEqual([
        'group-1',
        'group-2',
        'row-2-10',
    ]);
    expect(rows[0]).toMatchObject({
        kind: 'group',
        collapsed: true,
        planCount: 2,
    });
    expect(rows[1]).toMatchObject({
        kind: 'group',
        collapsed: false,
        planCount: 1,
    });
});

test('the plan count of a heading follows the filters', () => {
    const rows = buildRows(
        roomTypes,
        { roomTypeId: '', ratePlanId: '11' },
        new Set([1]),
    );

    expect(rows).toHaveLength(1);
    expect(rows[0]).toMatchObject({ collapsed: true, planCount: 1 });
});

test('toggling collapses a room type and expands it again without changing the old set', () => {
    const none = new Set<number>();
    const collapsed = toggleCollapsed(none, 1);

    expect([...collapsed]).toEqual([1]);
    expect([...toggleCollapsed(collapsed, 1)]).toEqual([]);
    expect([...toggleCollapsed(collapsed, 2)].sort((a, b) => a - b)).toEqual([
        1, 2,
    ]);
    expect(none.size).toBe(0);
});

test('a plan note says what a plan follows and what a package stay is', () => {
    const base = plan(10, 'Basic');

    expect(planNote(base)).toBeNull();
    expect(
        planNote({ ...base, derived: true, followsName: 'Basic Rate' }),
    ).toBe('Follows Basic Rate');
    expect(
        planNote({
            ...base,
            pricingBasis: 'package',
            fixedNights: 2,
            packageUnit: 'per_guest',
        }),
    ).toBe('Package, 2 nights, per adult');
    expect(
        planNote({
            ...base,
            pricingBasis: 'package',
            fixedNights: 1,
            packageUnit: 'per_room',
        }),
    ).toBe('Package, 1 night, per room');
});

const night = (date: string, units: number, sold: number) => ({
    date,
    units,
    sold,
    open: units - sold,
});

test('occupancy adds the sold and sellable units of the room types and rounds the percent', () => {
    const types: RoomType[] = [
        { ...roomTypes[0], availability: [night('2026-10-05', 10, 3)] },
        { ...roomTypes[1], availability: [night('2026-10-05', 3, 1)] },
    ];

    expect(occupancyOn(types, '2026-10-05')).toEqual({
        sold: 4,
        units: 13,
        percent: 31,
    });
});

test('occupancy is zero when a date has no sellable units', () => {
    expect(occupancyOn(roomTypes, '2026-10-05')).toEqual({
        sold: 0,
        units: 0,
        percent: 0,
    });
});

test('availability is indexed by date', () => {
    const type = { ...roomTypes[0], availability: [night('2026-10-05', 4, 1)] };

    expect(indexAvailability(type).get('2026-10-05')?.open).toBe(3);
});

const holidayRange = ['2026-12-24', '2026-12-25', '2026-12-26', '2026-12-27'];
const marketDate = (name: string, startsOn: string, endsOn = startsOn) =>
    ({
        name,
        startsOn,
        endsOn,
        calendarId: 1,
    }) as App.Data.Rates.MarketDateData;

test('one bar covers the days of a date, with the shorter date above it', () => {
    const { bars, more, lanes } = layoutMarketDates(
        [
            marketDate('School break', '2026-12-05', '2026-12-31'),
            marketDate('Christmas', '2026-12-25'),
            marketDate('Fair', '2026-12-26', '2026-12-27'),
            marketDate('New year', '2027-01-01'),
        ],
        holidayRange,
    );

    expect(lanes).toBe(2);
    expect(more).toEqual([]);
    expect(
        bars.map((bar) => [
            bar.marketDate.name,
            bar.lane,
            bar.start,
            bar.span,
            bar.before,
            bar.after,
        ]),
    ).toEqual([
        ['Christmas', 0, 1, 1, false, false],
        ['Fair', 0, 2, 2, false, false],
        ['School break', 1, 0, 4, true, true],
    ]);
});

test('different categories have separate tracks even on different days', () => {
    const holiday = {
        ...marketDate('Christmas', holidayRange[1]),
        calendarId: 2,
        source: 'malaysia_public_holidays' as const,
    };
    const fair = { ...marketDate('Fair', holidayRange[2]), source: null };
    const { bars } = layoutMarketDates([holiday, fair], holidayRange);
    expect(bars.map((bar) => bar.lane)).toEqual([0, 1]);
});

test('manual events use their own calendar rows and reuse a row on separate days', () => {
    const { bars } = layoutMarketDates(
        [
            {
                ...marketDate('Fair', holidayRange[0]),
                calendarId: 10,
                source: null,
            },
            {
                ...marketDate('Conference', holidayRange[1]),
                calendarId: 11,
                source: null,
            },
            {
                ...marketDate('Festival', holidayRange[2]),
                calendarId: 10,
                source: null,
            },
        ],
        holidayRange,
    );
    expect(bars.map((bar) => bar.lane)).toEqual([0, 1, 0]);
});

test('tracks share space before any dates are hidden', () => {
    const events = Array.from({ length: 5 }, (_, i) => ({
        ...marketDate(String(i), holidayRange[0]),
        source: null,
    }));
    const holiday = {
        ...marketDate('Christmas', holidayRange[1]),
        calendarId: 2,
        source: 'malaysia_public_holidays' as const,
    };
    const { bars, lanes, more } = layoutMarketDates(
        [...events, holiday],
        holidayRange,
    );
    expect(lanes).toBe(5);
    expect(bars).toHaveLength(6);
    expect(more).toEqual([]);
});

test('dates past the last line are counted by day', () => {
    const { bars, more, lanes } = layoutMarketDates(
        ['A', 'B', 'C', 'D', 'E', 'F'].map((name) =>
            marketDate(name, '2026-12-25', '2026-12-26'),
        ),
        holidayRange,
    );

    expect(lanes).toBe(5);
    expect(bars.map((bar) => bar.marketDate.name)).toEqual([
        'A',
        'B',
        'C',
        'D',
    ]);
    expect(
        more.map(({ index, dates }) => [index, dates.map((item) => item.name)]),
    ).toEqual([
        [1, ['E', 'F']],
        [2, ['E', 'F']],
    ]);
});

test('no holidays or events take no lines', () => {
    expect(layoutMarketDates([], holidayRange).lanes).toBe(0);
});
