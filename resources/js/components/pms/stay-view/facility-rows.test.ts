import { expect, test } from 'vite-plus/test';
import {
    buildFacilityRows,
    facilityCellNumber,
    facilityCellView,
} from './facility-rows';

type Facility = App.Data.Facilities.FacilityTimelineRowData;
type Cell = App.Data.Facilities.FacilityDayCellData;

const hall: Facility = {
    id: 1,
    name: 'Riverside Hall',
    kind: 'facility',
    capacity: 1,
    single: true,
    unit: 'item',
    bookedBy: 'item',
};
const walk: Facility = {
    id: 2,
    name: 'Night Walk',
    kind: 'activity',
    capacity: 20,
    single: false,
    unit: 'people',
    bookedBy: 'person',
};

const cell = (over: Partial<Cell> = {}): Cell => ({
    facilityId: 1,
    date: '2026-10-20',
    booked: 1,
    full: false,
    bookings: 1,
    tentative: 0,
    ...over,
});

test('a day with no booking has no bar', () => {
    expect(facilityCellView(hall, undefined).count).toBeNull();
    expect(
        facilityCellView(walk, cell({ bookings: 0, booked: 0 })).count,
    ).toBeNull();
});

test('a bar counts the most booked at one time, and says Full when it reaches How many', () => {
    const view = facilityCellView(walk, cell({ booked: 12, bookings: 3 }));

    expect(view.count).toBe(12);
    expect(view.full).toBe(false);
    expect(view.title).toBe('12 of 20 people booked at the busiest time');
    expect(facilityCellView(hall, cell({ full: true })).full).toBe(true);
});

test('a day with only Tentative bookings is hatched and counts them; a mixed day says how many are tentative', () => {
    const held = facilityCellView(
        walk,
        cell({ booked: 0, bookings: 2, tentative: 2 }),
    );

    expect(held).toMatchObject({ count: 2, tentative: true });
    expect(held.title).toBe('2 tentative bookings');

    const mixed = facilityCellView(
        walk,
        cell({ booked: 5, bookings: 2, tentative: 1 }),
    );

    expect(mixed).toMatchObject({ count: 5, tentative: false });
    expect(mixed.title).toContain('1 tentative');
});

test('Activities come before Facilities, each a heading then its rows', () => {
    expect(buildFacilityRows([], new Set())).toEqual([]);
    expect(
        buildFacilityRows([hall, walk], new Set()).map((row) => row.key),
    ).toEqual([
        'group-activities',
        'facility-2',
        'group-facilities',
        'facility-1',
    ]);
});

test('each section folds on its own to its heading', () => {
    expect(
        buildFacilityRows([hall, walk], new Set(['activities'])).map(
            (row) => row.key,
        ),
    ).toEqual(['group-activities', 'group-facilities', 'facility-1']);
    expect(
        buildFacilityRows([hall, walk], new Set(['facilities'])).map(
            (row) => row.key,
        ),
    ).toEqual(['group-activities', 'facility-2', 'group-facilities']);
});

test('a section with no rows is left out', () => {
    expect(buildFacilityRows([hall], new Set()).map((row) => row.key)).toEqual([
        'group-facilities',
        'facility-1',
    ]);
});

test('Occupancy is blank when no one is booked, and Availability warns when nothing is left', () => {
    expect(
        facilityCellNumber('occupancy', { used: 0, free: 5, blocked: false }),
    ).toEqual({ text: '', warning: false });
    expect(
        facilityCellNumber('occupancy', { used: 2, free: 3, blocked: false })
            .text,
    ).toBe('2');
    expect(
        facilityCellNumber('availability', {
            used: 5,
            free: 0,
            blocked: false,
        }),
    ).toEqual({ text: '0', warning: true });
});
